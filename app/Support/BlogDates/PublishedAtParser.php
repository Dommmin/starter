<?php

namespace App\Support\BlogDates;

/**
 * Strict RFC 3339 instant parser for the blog date audit: whole seconds and
 * a mandatory `Z` or `±HH:MM` offset, no fractions. Returns a UTC unix
 * timestamp, or null when the value is malformed or not a real date.
 */
final class PublishedAtParser
{
    private const string PATTERN = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:Z|([+-])(\d{2}):(\d{2}))$/D';

    public static function toTimestamp(string $value): ?int
    {
        if (preg_match(self::PATTERN, $value, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        [$year, $month, $day, $hour, $minute, $second] = array_map('intval', array_slice($m, 1, 6));

        if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        $offset = 0;
        $sign = $m[7] ?? null;

        if ($sign !== null) {
            $offsetHour = (int) ($m[8] ?? 0);
            $offsetMinute = (int) ($m[9] ?? 0);

            if ($offsetHour > 23 || $offsetMinute > 59) {
                return null;
            }

            $offset = ($offsetHour * 3600 + $offsetMinute * 60) * ($sign === '-' ? -1 : 1);
        }

        return gmmktime($hour, $minute, $second, $month, $day, $year) - $offset;
    }
}
