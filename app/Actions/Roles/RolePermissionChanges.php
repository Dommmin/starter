<?php

namespace App\Actions\Roles;

use App\Actions\Audit\RecordAuditEvent;
use Illuminate\Support\Str;

/**
 * The permissions a role gained and lost, as audit changes: one per section
 * (`permissions.users`: old lists the removed abilities, new the added ones).
 * The audit screen cuts a long value, so one list of every permission of a
 * broad role would hide the last ones; the abilities of one section fit.
 */
class RolePermissionChanges
{
    /**
     * @param  array<array-key, string>  $before
     * @param  array<array-key, string>  $after
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function between(array $before, array $after): array
    {
        $removed = self::bySection(array_diff($before, $after));
        $added = self::bySection(array_diff($after, $before));

        $sections = array_keys($removed + $added);
        sort($sections);

        $changes = [];

        foreach ($sections as $section) {
            $changes["permissions.{$section}"] = RecordAuditEvent::change($removed[$section] ?? null, $added[$section] ?? null);
        }

        return $changes;
    }

    /**
     * @param  array<array-key, string>  $names
     * @return array<string, string> Section => its abilities, comma separated.
     */
    private static function bySection(array $names): array
    {
        sort($names);
        $sections = [];

        foreach ($names as $name) {
            $sections[Str::before($name, '.')][] = Str::after($name, '.');
        }

        return array_map(fn (array $abilities): string => implode(', ', $abilities), $sections);
    }
}
