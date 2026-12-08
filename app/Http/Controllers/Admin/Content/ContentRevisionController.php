<?php

namespace App\Http\Controllers\Admin\Content;

use App\Actions\Content\RestoreContentRevision;
use App\Data\Admin\Revisions\RevisionDiffData;
use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Services\Content\RevisionDiff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Compare and restore an earlier version of a page or article. The route
 * checks `update`; restoring a published record also requires `publish`.
 */
class ContentRevisionController extends Controller
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly RestoreContentRevision $restore,
        private readonly RevisionDiff $diff,
    ) {}

    public function pageChanges(Page $page, int $revision): RevisionDiffData
    {
        return $this->changes($page, $revision);
    }

    public function articleChanges(Article $article, int $revision): RevisionDiffData
    {
        return $this->changes($article, $revision);
    }

    public function page(Request $request, Page $page, int $revision): RedirectResponse
    {
        $this->restore($request, $page, $revision);

        return to_route('admin.pages.edit', $page);
    }

    public function article(Request $request, Article $article, int $revision): RedirectResponse
    {
        $this->restore($request, $article, $revision);

        return to_route('admin.articles.edit', $article);
    }

    private function changes(Page|Article $record, int $revisionId): RevisionDiffData
    {
        /** @var ContentRevision $revision */
        $revision = $this->snapshots->query($record)->findOrFail($revisionId);

        return $this->diff->handle($record, $revision);
    }

    private function restore(Request $request, Page|Article $record, int $revisionId): void
    {
        /** @var User $user */
        $user = $request->user();

        /** @var ContentRevision $revision */
        $revision = $this->snapshots->query($record)->findOrFail($revisionId);

        $isPublished = $record->translations()->get()->contains(
            static fn ($translation): bool => $translation->isPublished(),
        );

        abort_if($isPublished && ! $user->can('publish', $record::class), 403);

        $this->restore->handle($record, $revision, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.revisions.restored')]);
    }
}
