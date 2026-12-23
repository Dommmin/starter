<?php

namespace App\Actions\Content;

use App\Contracts\Content\Snapshotable;
use App\Data\Admin\Revisions\RevisionListItemData;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Support\Content\SnapshotSubjects;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;

/**
 * Share the earlier versions of the edited record as the `revisions` page
 * prop, only for users who may change it. Every version carries the
 * address of its comparison and, for a user who may restore it, of its
 * restore: a published page or article also needs `publish`.
 */
class ShareContentRevisions
{
    public function __construct(private readonly ContentSnapshots $snapshots) {}

    public function handle(?User $user, Page|Article|(Snapshotable&Model) $record): void
    {
        if ($user === null || ! $user->can('update', $record)) {
            return;
        }

        $restores = ! ($record instanceof Page || $record instanceof Article) || $user->can('updateContent', $record);

        Inertia::share('revisions', array_values($this->snapshots->query($record)
            ->with('author')
            ->orderByDesc('id')
            ->limit(ContentSnapshots::KEEP)
            ->get()
            ->map(fn (ContentRevision $revision): RevisionListItemData => RevisionListItemData::fromRevision(
                $revision,
                $this->address($record, $revision, 'show'),
                $restores ? $this->address($record, $revision, 'restore') : null,
            ))
            ->all()));
    }

    /**
     * The route of the record type for `show` (the comparison) or `restore`;
     * pages and articles keep their own routes.
     */
    private function address(Page|Article|(Snapshotable&Model) $record, ContentRevision $revision, string $action): string
    {
        return match (true) {
            $record instanceof Page => route("admin.pages.revisions.{$action}", [$record, $revision->id]),
            $record instanceof Article => route("admin.articles.revisions.{$action}", [$record, $revision->id]),
            default => route("admin.records.revisions.{$action}", [$this->typeKey($record), $record->getKey(), $revision->id]),
        };
    }

    private function typeKey(Snapshotable&Model $record): string
    {
        $key = array_search($record::class, SnapshotSubjects::MAP, true);

        abort_if($key === false, 404);

        return $key;
    }
}
