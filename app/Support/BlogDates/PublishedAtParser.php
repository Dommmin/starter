<?php

namespace App\Support\BlogDates;

use DateTimeImmutable;

/**
 * Strict RFC 3339 instant parser for the blog date audit: whole seconds and
 * a mandatory `Z` or `±HH:MM` offset, no fractions. Returns a UTC unix
 * timestamp, or null when the value is malformed or not a real date.
 */
final class PublishedAtParser
{
    private const string PATTERN = '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:Z|[+-](\d{2}):(\d{2}))$/D';

    public static function toTimestamp(string $value): ?int
    {
        if (preg_match(self::PATTERN, $value, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        [$year, $month, $day, $hour, $minute, $second] = array_map('intval', array_slice($m, 1, 6));

        if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        if ((int) ($m[7] ?? 0) > 23 || (int) ($m[8] ?? 0) > 59) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP', $value);

        return $date === false ? null : $date->getTimestamp();
    }
}
