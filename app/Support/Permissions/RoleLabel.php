<?php

namespace App\Support\Permissions;

use App\Enums\UserRole;

/**
 * How a role is called on screen: built-in roles are translated, roles made
 * in the panel are shown by their name.
 */
final class RoleLabel
{
    public static function of(string $name): string
    {
        return UserRole::tryFrom($name) === null ? $name : (string) __("admin.users.role.{$name}");
    }
}
