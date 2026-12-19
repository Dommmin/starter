<?php

namespace App\Actions\Content;

use App\Actions\Audit\RecordAuditEvent;
use App\Contracts\Content\Snapshotable;
use App\Enums\AuditAction;
use App\Models\ContentRevision;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bring back the content of an earlier revision of a service, faq, menu item
 * or home section. The publication state, the position and a menu parent stay
 * as they are now, and the replaced content is stored first, so a restore can
 * be undone.
 *
 * A version that points to a record which no longer exists, or that would
 * break a rule of the record (a taken slug, the menu structure), is refused
 * before anything is written.
 */
class RestoreRecordRevision
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly RecordAuditEvent $audit,
        private readonly ApplySnapshot $apply,
    ) {}

    /**
     * @throws ValidationException When the revision cannot be applied.
     */
    public function handle(Snapshotable&Model $record, ContentRevision $revision, User $actor): void
    {
        DB::transaction(function () use ($record, $revision, $actor): void {
            /** @var Snapshotable&Model $locked */
            $locked = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            $replaced = $this->snapshots->capture($locked);

            // Refused before anything is stored, so a version that does not
            // fit the record leaves no trace.
            $this->apply->handle($locked, $revision->snapshot, $actor);

            $this->snapshots->record($locked, $actor->id, $replaced);

            $this->audit->handle(
                AuditAction::RecordRevisionRestored,
                $locked,
                $actor,
                ['revision' => RecordAuditEvent::change(null, $revision->id)],
            );
        });
    }
}
