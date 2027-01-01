<?php

namespace App\Support\BlogDates;

use App\Support\Import\CsvReader;

/**
 * Loads and validates the export CSV for `audit:blog-dates`. Any problem
 * makes the whole input invalid; messages carry line numbers only, never
 * the content of a record.
 */
final class BlogDatesCsv
{
    public const int MAX_BYTES = 1048576;

    public const int MAX_ROWS = 1000;

    /** @var list<string> */
    private const array COLUMNS = ['locale', 'slug', 'published_at'];

    /**
     * @return array{rows: list<array{line: int, locale: string, slug: string, timestamp: int}>, errors: list<string>}
     */
    public static function load(string $path): array
    {
        if (preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $path) === 1 || is_link($path) || ! is_file($path) || ! is_readable($path)) {
            return self::failed('The input must be a readable local CSV file.');
        }

        $size = filesize($path);

        if ($size === false || $size > self::MAX_BYTES) {
            return self::failed('The CSV file must not exceed 1 MiB.');
        }

        $csv = CsvReader::read($path, self::COLUMNS, self::COLUMNS, self::MAX_ROWS);

        // CsvReader messages can echo untrusted header names, so they are
        // replaced by one fixed message.
        if ($csv['errors'] !== []) {
            return self::failed('The CSV file must have the header locale,slug,published_at and 1–1000 well-formed records.');
        }

        $rows = [];
        $errors = [];
        $firstLineOf = [];

        foreach ($csv['rows'] as ['line' => $line, 'cells' => $cells]) {
            if (trim($cells['locale']) === '' || trim($cells['slug']) === '' || trim($cells['published_at']) === '') {
                $errors[] = "Line {$line}: locale, slug and published_at are required.";

                continue;
            }

            if (str_contains($cells['locale'], "\0") || str_contains($cells['slug'], "\0")) {
                $errors[] = "Line {$line}: locale and slug must not contain NUL characters.";

                continue;
            }

            $timestamp = PublishedAtParser::toTimestamp($cells['published_at']);

            if ($timestamp === null) {
                $errors[] = "Line {$line}: published_at must be an RFC 3339 date with seconds and a Z or ±HH:MM offset.";

                continue;
            }

            $key = $cells['locale']."\0".$cells['slug'];

            if (isset($firstLineOf[$key])) {
                $errors[] = "Line {$line}: repeats the locale and slug of line {$firstLineOf[$key]}.";

                continue;
            }

            $firstLineOf[$key] = $line;
            $rows[] = ['line' => $line, 'locale' => $cells['locale'], 'slug' => $cells['slug'], 'timestamp' => $timestamp];
        }

        return $errors === [] ? ['rows' => $rows, 'errors' => []] : ['rows' => [], 'errors' => $errors];
    }

    /**
     * @return array{rows: list<never>, errors: list<string>}
     */
    private static function failed(string $message): array
    {
        return ['rows' => [], 'errors' => [$message]];
    }
}
