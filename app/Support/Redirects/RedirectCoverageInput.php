<?php

namespace App\Support\Redirects;

use App\Enums\RedirectStatus;
use App\Support\Import\CsvReader;
use App\Support\Import\CsvValue;

/**
 * Reads and validates the CSV of the redirect coverage audit: the columns
 * and normalization of the redirect import (`source`, `target`, optional
 * `status_code` and `is_active`), but a local file only and without any
 * write. An invalid file yields errors and no rows. Messages name a line and
 * a field, never a cell value or a header, so a bad file cannot echo its
 * content into logs.
 *
 * @phpstan-type CoverageRow array{line: int, source_path: string, target: string, status_code: int, is_active: bool}
 */
final class RedirectCoverageInput
{
    public const int MAX_BYTES = 1048576;

    public const int MAX_ROWS = 1000;

    private const int MAX_SOURCE_LENGTH = 512;

    private const int MAX_TARGET_LENGTH = 2048;

    /**
     * @return array{rows: list<CoverageRow>, errors: list<string>}
     */
    public static function read(string $path): array
    {
        $fileError = self::fileError($path);

        if ($fileError !== null) {
            return ['rows' => [], 'errors' => [$fileError]];
        }

        $csv = CsvReader::read($path, ['source', 'target', 'status_code', 'is_active'], ['source', 'target'], self::MAX_ROWS);

        if ($csv['errors'] !== []) {
            // The reader's messages may quote header names from the file.
            return ['rows' => [], 'errors' => ['The CSV structure is invalid: check the header (source, target, optional status_code and is_active), the number of cells per row and that the file has 1 to '.self::MAX_ROWS.' records.']];
        }

        $rows = [];
        $errors = [];
        $firstLineOf = [];

        foreach ($csv['rows'] as $record) {
            $line = $record['line'];
            $source = self::source($record['cells']['source'] ?? '');
            $target = self::target($record['cells']['target'] ?? '');
            $status = self::status($record['cells']['status_code'] ?? '');
            $active = CsvValue::boolean($record['cells']['is_active'] ?? null, true);

            foreach (['source' => $source, 'target' => $target, 'status_code' => $status] as $field => $value) {
                if ($value === null) {
                    $errors[] = sprintf('Line %d: %s is missing or invalid.', $line, $field);
                }
            }

            if (is_string($active)) {
                $errors[] = sprintf('Line %d: is_active is invalid.', $line);
            }

            if ($source === null || $target === null || $status === null || is_string($active)) {
                continue;
            }

            if (isset($firstLineOf[$source])) {
                $errors[] = sprintf('Line %d: source repeats line %d after normalization.', $line, $firstLineOf[$source]);

                continue;
            }

            $firstLineOf[$source] = $line;
            $rows[] = ['line' => $line, 'source_path' => $source, 'target' => $target, 'status_code' => $status, 'is_active' => $active];
        }

        return $errors === [] ? ['rows' => $rows, 'errors' => []] : ['rows' => [], 'errors' => $errors];
    }

    /**
     * Only a local regular file within the size limit: no URL, stream
     * wrapper, device or pipe.
     */
    private static function fileError(string $path): ?string
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('#^[a-z][a-z0-9+.\-]+:#i', $path) === 1) {
            return 'The input must be a path to a local CSV file.';
        }

        if (is_link($path) || ! is_file($path) || ! is_readable($path)) {
            return 'The input file does not exist, is not a regular file or is not readable.';
        }

        $size = filesize($path);

        if ($size === false || $size === 0 || $size > self::MAX_BYTES) {
            return sprintf('The CSV file must be between 1 byte and %d bytes.', self::MAX_BYTES);
        }

        return null;
    }

    private static function source(string $cell): ?string
    {
        $value = CsvValue::text($cell);

        if ($value === null) {
            return null;
        }

        // `%FF` decodes to invalid UTF-8, which the normalization would
        // silently turn into `?`; such a source can never match a stored one.
        if (! mb_check_encoding(rawurldecode((string) preg_replace('/[?#].*$/s', '', $value)), 'UTF-8')) {
            return null;
        }

        $source = RedirectPath::source($value);

        // Lengths in characters like the `max` rule of the editor; NUL is
        // checked after normalization, where `%00` has been decoded.
        if ($source === '/' || mb_strlen($source) > self::MAX_SOURCE_LENGTH
            || preg_match('/[\x00-\x1F\x7F]/', $source) === 1 || RedirectPath::isReserved($source)) {
            return null;
        }

        return $source;
    }

    private static function target(string $cell): ?string
    {
        $value = CsvValue::text($cell);

        if ($value === null) {
            return null;
        }

        $target = RedirectPath::target($value);

        return mb_strlen($target) <= self::MAX_TARGET_LENGTH && RedirectPath::isValidTarget($target) ? $target : null;
    }

    /**
     * A blank cell means the default 301; any other value must be a
     * supported code, so a typo is never replaced by the default.
     */
    private static function status(string $cell): ?int
    {
        $status = CsvValue::integer($cell) ?? RedirectStatus::Permanent->value;

        return is_int($status) && RedirectStatus::tryFrom($status) !== null ? $status : null;
    }
}
