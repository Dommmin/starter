<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\User;
use App\Support\Permissions\GrantGuard;

/**
 * Who manages user accounts. An account that holds a permission the actor
 * does not hold can be neither edited nor deleted by them. Nobody deletes
 * their own account from the panel (that is the self-service settings flow).
 * Business guards that depend on other rows (last administrator, own role,
 * the role to assign) live in the user actions.
 */
class UserPolicy
{
    public function __construct(private readonly GrantGuard $grantGuard) {}

    /**
     * Determine whether the user can list and manage user accounts.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermission(Permission::UsersViewAny);
    }

    /**
     * Determine whether the user can create accounts.
     */
    public function create(User $user): bool
    {
        return $user->hasPermission(Permission::UsersCreate);
    }

    /**
     * Determine whether the user can edit the account and its role.
     */
    public function update(User $user, User $target): bool
    {
        return $user->hasPermission(Permission::UsersUpdate)
            && $this->grantGuard->coversAccount($user, $target);
    }

    /**
     * Determine whether the user can permanently delete the account.
     */
    public function delete(User $user, User $target): bool
    {
        return $user->hasPermission(Permission::UsersDelete)
            && $user->isNot($target)
            && $this->grantGuard->coversAccount($user, $target);
    }
}
