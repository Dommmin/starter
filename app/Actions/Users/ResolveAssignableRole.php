<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Repositories\Roles\RoleRepository;
use App\Support\Permissions\GrantGuard;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * The role to be put on an account, locked so it cannot be changed or deleted
 * until the assignment is committed. Nobody assigns a role that grants more
 * than they hold. Must run inside the caller's transaction, after
 * LockAccounts.
 */
class ResolveAssignableRole
{
    public function __construct(
        private readonly RoleRepository $roles,
        private readonly GrantGuard $grantGuard,
    ) {}

    /**
     * @param  User|null  $actor  Null when the change comes from the console.
     *
     * @throws ValidationException When the role is gone or broader than the actor's permissions (`role`).
     */
    public function handle(?User $actor, string $name): Role
    {
        $role = $this->roles->findByNameForUpdate($name);

        if ($role === null) {
            throw ValidationException::withMessages(['role' => __('admin.users.roleMissing')]);
        }

        // A locking read: under MySQL a plain one may see an older snapshot.
        $permissions = $role->permissions()->sharedLock()->pluck('name')->all();

        if ($actor !== null && ! $this->grantGuard->covers($actor, $permissions)) {
            throw ValidationException::withMessages(['role' => __('admin.users.roleNotAllowed')]);
        }

        return $role;
    }
}
