<?php

namespace App\Http\Controllers\Admin\ChangeLog;

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Data\ChangeLog\ChangeSetData;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangeLog\UndoChangeSetRequest;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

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
    ) {}

    /**
     * The set with its steps, without the states they stored.
     */
    public function show(Request $request, ChangeSet $changeSet): ChangeSetData
    {
        $this->authorized($request, 'view', $changeSet);

        return ChangeSetData::fromSet($changeSet);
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
    public function undoEntry(Request $request, ChangeEntry $changeEntry): RedirectResponse
    {
        $user = $this->authorized($request, 'undo', $changeEntry->changeSet()->firstOrFail());

        $validated = $request->validate(['force' => ['sometimes', 'boolean']]);

        return $this->respond($this->undoEntry->handle($changeEntry, $user, null, (bool) ($validated['force'] ?? false)));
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
