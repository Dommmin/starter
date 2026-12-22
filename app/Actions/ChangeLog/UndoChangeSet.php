<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\Article;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        // The controller authorizes the request; the action never undoes a
        // set of another user on its own.
        if ($actor->cannot('undo', $set)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($set, $actor, $forceEntryIds): UndoOutcomeData {
            $undoSet = $this->recorder->open($actor, ChangeSetSource::Undo, null, null, $set);
            // Entries undone one by one earlier, or pruned, are not open any
            // more: they are neither undone again nor counted as skipped.
            $entries = $set->entries()
                ->whereNull('undone_at')
                ->whereNull('pruned_at')
                ->reorder('position', 'desc')
                ->get();

            $undone = [];
            $conflicts = [];
            $refused = [];

            foreach ($entries as $entry) {
                $dependency = $this->dependency($entry, $entries, $undone);

                if ($dependency !== null) {
                    $refused[] = ['entryId' => $entry->id, 'reason' => $dependency];

                    continue;
                }

                try {
                    // One entry per savepoint: a record that cannot be
                    // restored takes only its own changes back.
                    $outcome = DB::transaction(fn (): UndoOutcomeData => $this->undoEntry->handle(
                        $entry,
                        $actor,
                        $undoSet,
                        in_array($entry->id, $forceEntryIds, true),
                    ));
                } catch (ValidationException $exception) {
                    $refused[] = ['entryId' => $entry->id, 'reason' => $this->reason($exception)];

                    continue;
                } catch (ModelNotFoundException) {
                    $refused[] = ['entryId' => $entry->id, 'reason' => 'missing'];

                    continue;
                }

                $undone = [...$undone, ...$outcome->undone];
                $conflicts = [...$conflicts, ...$outcome->conflicts];
                $refused = [...$refused, ...$outcome->refused];
            }

            // Nothing was undone: the set the undo was recorded in must
            // not stay behind as an empty one, and there is nothing to audit.
            if ($undone === []) {
                $undoSet->delete();
                $this->markUndoneWhenClosed($set, $actor);

                return new UndoOutcomeData($undone, $conflicts, $refused, null);
            }

            // The undo is done, not a draft: it leaves the open sets.
            $undoSet->forceFill(['status' => ChangeSetStatus::Published])->save();

            $skipped = count($conflicts) + count($refused);

            $this->markUndoneWhenClosed($set, $actor);

            $this->audit->handle(AuditAction::ChangeSetUndone, $set, $actor, [
                'undone' => RecordAuditEvent::change(null, count($undone)),
                'skipped' => RecordAuditEvent::change(null, $skipped),
            ]);

            return new UndoOutcomeData($undone, $conflicts, $refused, $undoSet->id);
        });
    }

    /**
     * The set counts as undone once no entry of it is open (neither undone
     * nor pruned): whatever was skipped keeps it open.
     */
    private function markUndoneWhenClosed(ChangeSet $set, User $actor): void
    {
        $open = $set->entries()->whereNull('undone_at')->whereNull('pruned_at')->exists();

        if (! $open && $set->undone_at === null && $set->entries()->exists()) {
            $set->forceFill(['undone_at' => now(), 'undone_by' => $actor->id])->save();
        }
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

    /**
     * The first message of a refused restore (a taken slug, a missing
     * target, a broken menu structure).
     */
    private function reason(ValidationException $exception): string
    {
        $message = Arr::first(Arr::flatten($exception->errors()));

        return is_string($message) && $message !== '' ? $message : 'invalid';
    }
}
