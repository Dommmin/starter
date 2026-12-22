<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PermissionCatalog;
use Spatie\Permission\Models\Role;

/**
 * Panel roles need `roles.manage`. Changing or deleting one is further limited
 * to roles made in the panel that the user does not hold and whose current
 * permissions the user holds. Names outside the closed set count too, as code
 * may still check them; whoever holds the whole closed set may change such a
 * role anyway, so it can be repaired.
 */
class RolePolicy
{
    public function __construct(
        private readonly GrantGuard $grantGuard,
        private readonly PermissionCatalog $catalog,
    ) {}

    /**
     * Determine whether the user can list the roles.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::RolesManage);
    }

    /**
     * Determine whether the user can open a role, built-in ones included.
     */
    public function view(User $user, Role $role): bool
    {
        return $user->hasPermission(Permission::RolesManage);
    }

    /**
     * Determine whether the user can create roles.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::RolesManage);
    }

    /**
     * Determine whether the user can change the role.
     */
    public function update(User $user, Role $role): bool
    {
        return $this->canChange($user, $role);
    }

    /**
     * Determine whether the user can delete the role.
     */
    public function delete(User $user, Role $role): bool
    {
        return $this->canChange($user, $role);
    }

    private function canChange(User $user, Role $role): bool
    {
        return $user->hasPermission(Permission::RolesManage)
            && UserRole::tryFrom($role->name) === null
            && ! $user->roles->contains(fn (mixed $held): bool => $role->is($held))
            && ($this->grantGuard->covers($user, $role->permissions->pluck('name')->all())
                || $this->grantGuard->covers($user, $this->catalog->names()));
    }
}
