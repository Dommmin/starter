<?php

namespace App\Policies;

use App\Enums\Permission;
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
        return $user->hasPermission(Permission::ProjectsViewAny);
    }

    /**
     * Determine whether the user can create projects.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsCreate);
    }

    /**
     * Determine whether the user can edit the project.
     */
    public function update(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsUpdate);
    }

    /**
     * Determine whether the user can change the public order of projects.
     */
    public function reorder(User $user): bool
    {
        return $user->hasPermission(Permission::ProjectsUpdate);
    }

    /**
     * Determine whether the user can permanently delete the project.
     */
    public function delete(User $user, Project $project): bool
    {
        return $user->hasPermission(Permission::ProjectsDelete);
    }
}
