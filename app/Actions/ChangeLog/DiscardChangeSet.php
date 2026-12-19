<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Navigation\DeleteMenuItem;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Enums\ChatRunStatus;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Throw a whole set of drafts away: every step is undone, the last one
 * first, and the set is closed as discarded.
 *
 * A hidden menu item the set created is deleted when it has no children:
 * undoing only hides it, and an invisible row nobody can see would stay
 * behind. Only an open set can be discarded; a published one is undone.
 */
class DiscardChangeSet
{
    public function __construct(
        private readonly UndoChangeSet $undoSet,
        private readonly DeleteMenuItem $deleteMenuItem,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function handle(ChangeSet $set, User $actor): UndoOutcomeData
    {
        // The controller authorizes the request; the action never discards
        // a set of another user on its own.
        if ($actor->cannot('discard', $set)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($set, $actor): UndoOutcomeData {
            // A double submit waits here for the first one and then sees the
            // set closed: the status is read from the locked row.
            $set = ChangeSet::query()->lockForUpdate()->findOrFail($set->id);

            if ($set->status !== ChangeSetStatus::Open) {
                throw ValidationException::withMessages(['set' => __('admin.changeSets.notOpen')]);
            }

            // The chat message that opened the set may still be writing into it.
            if ($this->hasActiveRun($set)) {
                throw ValidationException::withMessages(['set' => __('admin.changeSets.busy')]);
            }

            $outcome = $this->undoSet->handle($set, $actor);

            $this->deleteHiddenMenuItems($set, $actor);

            $set->forceFill(['status' => ChangeSetStatus::Discarded])->save();

            $this->audit->handle(AuditAction::ChangeSetDiscarded, $set, $actor, [
                'undone' => RecordAuditEvent::change(null, count($outcome->undone)),
                'skipped' => RecordAuditEvent::change(null, count($outcome->conflicts) + count($outcome->refused)),
            ]);

            return $outcome;
        });
    }

    /**
     * A chat message that is still queued or running may write into the set.
     */
    private function hasActiveRun(ChangeSet $set): bool
    {
        return ChatMessageRun::query()
            ->where('change_set_id', $set->id)
            ->whereIn('status', [ChatRunStatus::Queued->value, ChatRunStatus::Running->value])
            ->exists();
    }

    private function deleteHiddenMenuItems(ChangeSet $set, User $actor): void
    {
        $entries = $set->entries()
            ->where('operation', ChangeOperation::Create->value)
            ->where('subject_type', (new MenuItem)->getMorphClass())
            ->get();

        foreach ($entries as $entry) {
            $item = MenuItem::query()->whereKey($entry->subject_id)->first();

            if ($item === null || ! $item->hidden || $item->children()->exists() || $actor->cannot('delete', $item)) {
                continue;
            }

            $this->deleteMenuItem->handle($item, $actor);
        }
    }
}
