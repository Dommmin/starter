<?php

namespace App\Actions\Users;

use App\Data\Admin\Users\RoleOptionData;
use App\Models\User;
use App\Repositories\Roles\RoleRepository;
use App\Support\Permissions\GrantGuard;
use Spatie\Permission\Models\Role;

/**
 * The roles the actor may put on an account, for the account form. The
 * assignment itself checks again (ResolveAssignableRole).
 */
class ListAssignableRoles
{
    public function __construct(
        private readonly RoleRepository $roles,
        private readonly GrantGuard $grantGuard,
    ) {}

    /**
     * @return list<RoleOptionData>
     */
    public function handle(User $actor): array
    {
        return array_values($this->roles->all()
            ->filter(fn (Role $role): bool => $this->grantGuard->covers($actor, $role->permissions->pluck('name')->all()))
            ->map(fn (Role $role): RoleOptionData => RoleOptionData::of($role))
            ->all());
    }
}
