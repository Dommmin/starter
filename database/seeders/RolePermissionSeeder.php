<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Support\Permissions\GeneratedPermissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create every permission of the closed set (and of the generated resources)
 * and the three fixed panel roles, and give each role exactly the permissions
 * of `UserRole::permissions()` plus its share of the generated ones.
 *
 * Idempotent: a second run adds nothing and repairs a role whose permissions
 * drifted from the enums. The permission cache is dropped before and after, so
 * a long-running worker or a cached config never reads a stale matrix.
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $names = [
            ...array_map(fn (Permission $permission): string => $permission->value, Permission::cases()),
            ...GeneratedPermissions::names(),
        ];

        foreach ($names as $name) {
            PermissionModel::findOrCreate($name);
        }

        foreach (UserRole::cases() as $userRole) {
            $role = Role::findOrCreate($userRole->value);

            $role->syncPermissions([
                ...array_map(fn (Permission $permission): string => $permission->value, $userRole->permissions()),
                ...GeneratedPermissions::forRole($userRole),
            ]);
        }

        $registrar->forgetCachedPermissions();
    }
}
