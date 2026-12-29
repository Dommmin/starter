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

        return self::daysFromCivil($year, $month, $day) * 86400 + $hour * 3600 + $minute * 60 + $second - $offset;
    }

    /**
     * Days since 1970-01-01 in the proleptic Gregorian calendar. Unlike
     * `gmmktime`, the year is never remapped (0001–0100 stay in the first
     * century).
     */
    private static function daysFromCivil(int $year, int $month, int $day): int
    {
        $y = $month <= 2 ? $year - 1 : $year;
        $era = intdiv($y, 400);
        $yearOfEra = $y - $era * 400;
        $dayOfYear = intdiv(153 * ($month + ($month > 2 ? -3 : 9)) + 2, 5) + $day - 1;
        $dayOfEra = $yearOfEra * 365 + intdiv($yearOfEra, 4) - intdiv($yearOfEra, 100) + $dayOfYear;

        return $era * 146097 + $dayOfEra - 719468;
    }
}
