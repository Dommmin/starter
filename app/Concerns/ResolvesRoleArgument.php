<?php

namespace App\Concerns;

use App\Enums\UserRole;
use App\Repositories\Roles\RoleRepository;

/**
 * The role typed into a console command: the exact name of any role; the
 * built-in roles and `none` also in another letter case.
 */
trait ResolvesRoleArgument
{
    /**
     * The value that stands for no role.
     */
    private const string NO_ROLE = 'none';

    /**
     * @return string|false|null The role name, null for no role, false (with the error printed) for an unknown one.
     */
    private function resolveRole(string $input): string|false|null
    {
        $names = app(RoleRepository::class)->names();

        if (in_array($input, $names, true)) {
            return $input;
        }

        $lower = strtolower($input);

        if ($lower === self::NO_ROLE) {
            return null;
        }

        if (UserRole::tryFrom($lower) !== null) {
            return $lower;
        }

        $allowed = array_unique([...array_column(UserRole::cases(), 'value'), ...$names, self::NO_ROLE]);
        $this->error(sprintf('Unknown role "%s". Allowed values: %s.', $input, implode(', ', $allowed)));

        return false;
    }
}
