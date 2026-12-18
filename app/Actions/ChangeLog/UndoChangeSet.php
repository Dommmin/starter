<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Models\Article;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Bring a whole set of recorded steps back, the last step first. An entry
 * that cannot be undone (a conflict, a refused record) does not stop the
 * others: the outcome lists what was skipped.
 *
 * A page or an article the set created stays visible when a menu item of
 * the same set that points to it was skipped, so the menu never points at
 * the trash.
 */
class UndoChangeSet
{
    public function __construct(
        private readonly ChangeRecorder $recorder,
        private readonly UndoChangeEntry $undoEntry,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  list<int>  $forceEntryIds  Entries whose conflict the person accepted.
     */
    public function handle(ChangeSet $set, User $actor, array $forceEntryIds = []): UndoOutcomeData
    {
        return DB::transaction(function () use ($set, $actor, $forceEntryIds): UndoOutcomeData {
            $undoSet = $this->recorder->open($actor, ChangeSetSource::Undo, null, null, $set);
            $entries = $set->entries()->reorder('position', 'desc')->get();

            $undone = [];
            $conflicts = [];
            $refused = [];

            foreach ($entries as $entry) {
                $dependency = $this->dependency($entry, $entries, $undone);

                if ($dependency !== null) {
                    $refused[] = ['entryId' => $entry->id, 'reason' => $dependency];

                    continue;
                }

                $outcome = $this->undoEntry->handle($entry, $actor, $undoSet, in_array($entry->id, $forceEntryIds, true));

                $undone = [...$undone, ...$outcome->undone];
                $conflicts = [...$conflicts, ...$outcome->conflicts];
                $refused = [...$refused, ...$outcome->refused];
            }

            $skipped = count($conflicts) + count($refused);

            if ($skipped === 0) {
                $set->forceFill(['undone_at' => now(), 'undone_by' => $actor->id])->save();
            }

            $this->audit->handle(AuditAction::ChangeSetUndone, $set, $actor, [
                'undone' => RecordAuditEvent::change(null, count($undone)),
                'skipped' => RecordAuditEvent::change(null, $skipped),
            ]);

            return new UndoOutcomeData($undone, $conflicts, $refused, $undoSet->id);
        });
    }

    /**
     * Why a created page or article must stay: a menu item of the same set
     * points to it and was not undone.
     *
     * @param  Collection<int, ChangeEntry>  $entries
     * @param  list<int>  $undone
     */
    private function dependency(ChangeEntry $entry, Collection $entries, array $undone): ?string
    {
        if ($entry->operation !== ChangeOperation::Create) {
            return null;
        }

        if (! in_array($entry->subject_type, [(new Page)->getMorphClass(), (new Article)->getMorphClass()], true)) {
            return null;
        }

        $menuItem = (new MenuItem)->getMorphClass();

        foreach ($entries as $other) {
            if ($other->position <= $entry->position || in_array($other->id, $undone, true) || $other->subject_type !== $menuItem) {
                continue;
            }

            $after = $other->after ?? [];

            if (in_array($entry->subject_id, [$after['page_id'] ?? null, $after['article_id'] ?? null], true)) {
                return 'dependency';
            }
        }

        return null;
    }
}
