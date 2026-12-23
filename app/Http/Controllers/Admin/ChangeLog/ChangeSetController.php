<?php

namespace App\Http\Controllers\Admin\ChangeLog;

use App\Actions\ChangeLog\DiscardChangeSet;
use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Data\ChangeLog\ChangeSetData;
use App\Data\ChangeLog\PublishOutcomeData;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeLog\PublishChangeSetRequest;
use App\Http\Requests\Admin\ChangeLog\UndoChangeEntryRequest;
use App\Http\Requests\Admin\ChangeLog\UndoChangeSetRequest;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/**
 * The change log of programmatic content changes: the author of a set
 * inspects it and undoes one step or the whole set. A set of another user is
 * never seen and never undone.
 */
class ChangeSetController extends Controller
{
    public function __construct(
        private readonly UndoChangeSet $undoSet,
        private readonly UndoChangeEntry $undoEntry,
        private readonly PublishChangeSet $publishSet,
        private readonly DiscardChangeSet $discardSet,
    ) {}

    /**
     * The set with its steps, without the states they stored.
     */
    public function show(Request $request, ChangeSet $changeSet): ChangeSetData
    {
        $user = $this->authorized($request, 'view', $changeSet);

        return ChangeSetData::fromSet($changeSet, $user);
    }

    /**
     * Undo the steps of the set, the last one first.
     */
    public function undo(UndoChangeSetRequest $request, ChangeSet $changeSet): RedirectResponse
    {
        $user = $this->authorized($request, 'undo', $changeSet);

        return $this->respond($this->undoSet->handle($changeSet, $user, $request->forceEntryIds()));
    }

    /**
     * Undo one step of a set.
     */
    public function undoEntry(UndoChangeEntryRequest $request, ChangeEntry $changeEntry): RedirectResponse
    {
        $user = $this->authorized($request, 'undo', $changeEntry->changeSet()->firstOrFail());

        return $this->respond($this->undoEntry->handle($changeEntry, $user, null, $request->force()));
    }

    /**
     * Make the drafts of the set visible to visitors.
     */
    public function publish(PublishChangeSetRequest $request, ChangeSet $changeSet): RedirectResponse
    {
        $user = $this->authorized($request, 'publish', $changeSet);

        return $this->respondPublish($this->guarded(fn (): PublishOutcomeData => $this->publishSet->handle($changeSet, $user, $request->homeSectionIds())));
    }

    /**
     * Throw the drafts of the set away.
     */
    public function discard(Request $request, ChangeSet $changeSet): RedirectResponse
    {
        $user = $this->authorized($request, 'discard', $changeSet);

        return $this->respond($this->guarded(fn (): UndoOutcomeData => $this->discardSet->handle($changeSet, $user)));
    }

    /**
     * The whole publish or discard is one transaction: what went wrong
     * inside it leaves nothing behind, and the person gets one plain
     * message instead of the details of the failure.
     *
     * @template TOutcome
     *
     * @param  Closure(): TOutcome  $handle
     * @return TOutcome
     */
    private function guarded(Closure $handle): mixed
    {
        try {
            return $handle();
        } catch (AuthorizationException|ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ValidationException::withMessages(['set' => __('admin.changeSets.failed')]);
        }
    }

    /**
     * The outcome goes back with the redirect; a step the person must decide
     * about comes back as an error under `conflicts`, with the entry and the
     * fields that differ.
     */
    private function respondPublish(PublishOutcomeData $outcome): RedirectResponse
    {
        Inertia::flash('publishOutcome', $outcome->toArray());

        if ($outcome->conflicts === []) {
            return back();
        }

        return back()->withErrors([
            'conflicts' => collect($outcome->conflicts)
                ->map(fn (array $conflict): string => sprintf('#%d: %s', $conflict['entryId'], implode(', ', $conflict['fields'])))
                ->implode('; '),
        ]);
    }

    private function authorized(Request $request, string $ability, ChangeSet $changeSet): User
    {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize($ability, $changeSet);

        return $user;
    }

    /**
     * The outcome goes back with the redirect; a step the person must decide
     * about comes back as an error under `conflicts`, with the entry and the
     * fields that differ.
     */
    private function respond(UndoOutcomeData $outcome): RedirectResponse
    {
        Inertia::flash('undoOutcome', $outcome->toArray());

        if ($outcome->conflicts === []) {
            return back();
        }

        return back()->withErrors([
            'conflicts' => collect($outcome->conflicts)
                ->map(fn (array $conflict): string => sprintf('#%d: %s', $conflict['entryId'], implode(', ', $conflict['fields'])))
                ->implode('; '),
        ]);
    }
}
