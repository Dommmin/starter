<?php

namespace App\Policies;

use App\Models\ChangeSet;
use App\Models\User;

/**
 * A change set belongs to the person whose programmatic changes it records:
 * only they see it and undo it. No role grants access to somebody else's set.
 */
class ChangeSetPolicy
{
    /**
     * Determine whether the user can inspect the set and its entries.
     */
    public function view(User $user, ChangeSet $changeSet): bool
    {
        return $user->id === $changeSet->user_id;
    }

    /**
     * Determine whether the user can undo the steps of the set.
     */
    public function undo(User $user, ChangeSet $changeSet): bool
    {
        return $user->id === $changeSet->user_id;
    }

    /**
     * Determine whether the user can publish the drafts of the set.
     */
    public function publish(User $user, ChangeSet $changeSet): bool
    {
        return $user->id === $changeSet->user_id;
    }

    /**
     * Determine whether the user can discard the drafts of the set.
     */
    public function discard(User $user, ChangeSet $changeSet): bool
    {
        return $user->id === $changeSet->user_id;
    }
}
