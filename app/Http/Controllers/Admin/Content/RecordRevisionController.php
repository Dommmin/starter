<?php

namespace App\Http\Controllers\Admin\Content;

use App\Actions\Content\RestoreRecordRevision;
use App\Contracts\Content\Snapshotable;
use App\Data\Admin\Revisions\RevisionDiffData;
use App\Http\Controllers\Controller;
use App\Models\ContentRevision;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Services\Content\RevisionDiff;
use App\Support\Content\SnapshotSubjects;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Compare and restore an earlier version of a service, faq, menu item or
 * home section. The record is resolved from the type key first, so an unknown
 * type or a missing record is a 404; the 'update' ability of the resolved
 * record guards both routes.
 */
class RecordRevisionController extends Controller
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly RestoreRecordRevision $restore,
        private readonly RevisionDiff $diff,
    ) {}

    public function show(Request $request, string $type, int $id, int $revision): RevisionDiffData
    {
        $record = $this->authorizedRecord($request, $type, $id);

        return $this->diff->handleRecord($record, $this->revisionOf($record, $revision));
    }

    public function restore(Request $request, string $type, int $id, int $revision): RedirectResponse
    {
        $record = $this->authorizedRecord($request, $type, $id);

        /** @var User $user */
        $user = $request->user();

        $this->restore->handle($record, $this->revisionOf($record, $revision), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.revisions.restored')]);

        return back();
    }

    private function authorizedRecord(Request $request, string $type, int $id): Snapshotable&Model
    {
        $record = SnapshotSubjects::resolve($type, $id);

        Gate::forUser($request->user())->authorize('update', $record);

        return $record;
    }

    private function revisionOf(Snapshotable&Model $record, int $revisionId): ContentRevision
    {
        /** @var ContentRevision $revision */
        $revision = $this->snapshots->query($record)->findOrFail($revisionId);

        return $revision;
    }
}
