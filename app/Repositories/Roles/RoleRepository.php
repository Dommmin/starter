<?php

namespace App\Repositories\Roles;

use App\Enums\UserRole;
use App\Models\Role;
use Illuminate\Support\Collection;

/**
 * The panel roles in the order the screens list them.
 */
class RoleRepository
{
    /**
     * The role with exactly this name, locked until the transaction ends.
     * MySQL compares names without regard to letter case, so the exact match
     * is made here.
     */
    public function findByNameForUpdate(string $name): ?Role
    {
        return Role::query()
            ->where('guard_name', 'web')
            ->where('name', $name)
            ->lockForUpdate()
            ->get()
            ->first(fn (Role $role): bool => $role->name === $name);
    }

    /**
     * @return list<string> Built-in roles first, then the others by name.
     */
    public function names(): array
    {
        return array_values(Role::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->sortBy($this->order(...))
            ->all());
    }

    /**
     * Built-in roles first, in the order of the enum, then the others by name;
     * with permissions and the number of accounts.
     *
     * @return Collection<int, Role>
     */
    public function all(): Collection
    {
        return Role::query()
            ->where('guard_name', 'web')
            // The second one for the policy, which each row of a list asks.
            ->with(['permissions', 'accountsWithDirectPermissions'])
            ->withCount('users')
            ->get()
            ->sortBy(fn (Role $role): array => $this->order($role->name))
            ->values()
            ->toBase();
    }

    /**
     * @return array{int, string}
     */
    private function order(string $name): array
    {
        $builtIn = array_flip(array_column(UserRole::cases(), 'value'));

        return [$builtIn[$name] ?? count($builtIn), mb_strtolower($name)];
    }
}
