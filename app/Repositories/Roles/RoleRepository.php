<?php

namespace App\Repositories\Roles;

use App\Enums\UserRole;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/**
 * The panel roles in the order the screens list them.
 */
class RoleRepository
{
    /**
     * Built-in roles first, in the order of the enum, then the others by name;
     * with permissions and the number of accounts.
     *
     * @return Collection<int, Role>
     */
    public function all(): Collection
    {
        $builtIn = array_flip(array_column(UserRole::cases(), 'value'));

        return Role::query()
            ->where('guard_name', 'web')
            ->with('permissions')
            ->withCount('users')
            ->get()
            ->sortBy(fn (Role $role): array => [$builtIn[$role->name] ?? count($builtIn), mb_strtolower($role->name)])
            ->values()
            ->toBase();
    }
}
