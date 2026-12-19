<?php

namespace App\Actions\Content;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Support\Facades\DB;

/**
 * Bring back the texts of an earlier revision: titles, descriptions, bodies
 * and, for pages, the layout and sections.
 *
 * Slugs, publication status and dates never change, so restoring cannot
 * publish anything or break an address. A language that no longer has a
 * translation is skipped. The replaced content is stored first, so a restore
 * can be undone.
 */
class RestoreContentRevision
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly RecordAuditEvent $audit,
        private readonly ApplySnapshot $apply,
    ) {}

    public function handle(Page|Article $record, ContentRevision $revision, User $actor): void
    {
        DB::transaction(function () use ($record, $revision, $actor): void {
            $locked = $record::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            $replaced = $this->snapshots->capture($locked);

            $this->apply->handle($locked, $revision->snapshot, $actor);

            $this->snapshots->record($locked, $actor->id, $replaced);

            /** @var array<string, array<string, mixed>> $stored */
            $stored = $revision->snapshot['translations'] ?? [];
            $restored = array_values(array_intersect(
                array_keys($stored),
                $locked->translations()->pluck('locale')->all(),
            ));

            $this->audit->handle(
                $locked instanceof Page ? AuditAction::PageRevisionRestored : AuditAction::ArticleRevisionRestored,
                $locked,
                $actor,
                [
                    'revision' => RecordAuditEvent::change(null, $revision->id),
                    'locales' => RecordAuditEvent::change(null, $restored),
                ],
            );
        });
    }
}
