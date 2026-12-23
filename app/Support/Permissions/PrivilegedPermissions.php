<?php

namespace App\Support\Permissions;

use App\Enums\Permission;

/**
 * The permissions that give power over other accounts. A role holding one is
 * reported like the administrator role, whatever it is called.
 */
final class PrivilegedPermissions
{
    private const array ALL = [
        Permission::UsersCreate,
        Permission::UsersUpdate,
        Permission::UsersDelete,
        Permission::RolesManage,
    ];

    /**
     * @param  iterable<string>  $names
     * @return list<string> The privileged names among the given ones, in a fixed order.
     */
    public static function among(iterable $names): array
    {
        $held = [...$names];

        return array_values(array_filter(
            array_map(fn (Permission $permission): string => $permission->value, self::ALL),
            fn (string $name): bool => in_array($name, $held, true),
        ));
    }
}
