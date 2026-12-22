<?php

namespace App\Support\Permissions;

use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * "Nobody grants more than they have": compares the effective permissions of
 * the actor, from the role and given directly, with the names to be granted.
 * No role name is special; an administrator passes by holding everything.
 */
class GrantGuard
{
    /**
     * Whether the actor holds every one of the permissions.
     *
     * @param  iterable<string>  $permissions
     */
    public function covers(User $actor, iterable $permissions): bool
    {
        $held = array_flip($this->held($actor));

        foreach ($permissions as $permission) {
            if (! isset($held[$permission])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the actor holds everything the account holds, from its role and
     * given directly. Names outside the closed set count too: code may still
     * check them.
     */
    public function coversAccount(User $actor, User $account): bool
    {
        return $this->covers($actor, $this->held($account));
    }

    /**
     * The names of the effective permissions of the account.
     *
     * @return list<string>
     */
    public function held(User $actor): array
    {
        // Explicit, so models of a list do not trip the lazy loading guard.
        $actor->loadMissing('permissions', 'roles.permissions');

        return array_values($actor->getAllPermissions()
            ->map(fn (Permission $permission): string => $permission->name)
            ->all());
    }
}
