<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Service;
use App\Models\User;

/**
 * Services are managed by admins and editors; a viewer lists them.
 * Only administrators may delete them.
 */
class ServicePolicy
{
    /**
     * Determine whether the user can list services in the panel.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::ServicesViewAny);
    }

    /**
     * Determine whether the user can create services.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::ServicesCreate);
    }

    /**
     * Determine whether the user can edit the service.
     */
    public function update(User $user, Service $service): bool
    {
        return $user->hasPermission(Permission::ServicesUpdate);
    }

    /**
     * Determine whether the user can change the public order of services.
     */
    public function reorder(User $user): bool
    {
        return $user->hasPermission(Permission::ServicesUpdate);
    }

    /**
     * Determine whether the user can permanently delete the service.
     */
    public function delete(User $user, Service $service): bool
    {
        return $user->hasPermission(Permission::ServicesDelete);
    }
}
