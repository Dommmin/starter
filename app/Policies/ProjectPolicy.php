<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

/**
 * Projects are managed by admins and editors; a viewer lists them.
 * Only administrators may delete them.
 */
class ProjectPolicy
{
    /**
     * Determine whether the user can list projects in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->canAccessAdminPanel();
    }

    /**
     * Determine whether the user can create projects.
     */
    public function create(User $user): bool
    {
        return $user->canEditContent();
    }

    /**
     * Determine whether the user can edit the project.
     */
    public function update(User $user, Project $project): bool
    {
        return $user->canEditContent();
    }

    /**
     * Determine whether the user can permanently delete the project.
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->isAdmin();
    }
}
