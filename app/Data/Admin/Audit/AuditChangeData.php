<?php

namespace App\Data\Admin\Audit;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One changed field of an audit entry: the value before and after the
 * change, or only the fact of the change when the content must not leave
 * the record.
 */
#[TypeScript]
class AuditChangeData extends Data
{
    /**
     * Longest value shown as is; a longer one is cut at a word boundary.
     */
    public const int MAX_LENGTH = 120;

    /**
     * @param  string|null  $old  Null when the field was empty or the change is redacted.
     * @param  string|null  $new  Null when the field was cleared or the change is redacted.
     * @param  bool  $redacted  True when only the fact of the change is recorded.
     */
    public function __construct(
        public string $field,
        public ?string $old,
        public ?string $new,
        public bool $redacted,
    ) {}

    /**
     * A recorded change of an audit entry. A redacted entry, an array value
     * and an unknown shape expose no values at all.
     */
    public static function fromChange(string $field, mixed $change): self
    {
        if (! is_array($change) || ! array_key_exists('old', $change) || ! array_key_exists('new', $change)) {
            return new self($field, null, null, true);
        }

        $old = $change['old'];
        $new = $change['new'];

        if (! self::isValue($old) || ! self::isValue($new)) {
            return new self($field, null, null, true);
        }

        return new self($field, self::text($old), self::text($new), false);
    }

    /**
     * Only a scalar (or an empty field) has a readable value.
     */
    private static function isValue(mixed $value): bool
    {
        return $value === null || is_scalar($value);
    }

    /**
     * The value as text; a boolean keeps its own token, so the UI can show
     * it as “yes” or “no” in the reader's language.
     */
    private static function text(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 'true' : 'false',
            is_string($value) => self::cut($value),
            default => (string) $value,
        };
    }

    private static function cut(string $value): string
    {
        if (mb_strlen($value) <= self::MAX_LENGTH) {
            return $value;
        }

        $cut = mb_substr($value, 0, self::MAX_LENGTH);
        $boundary = mb_strrpos($cut, ' ');

        return rtrim($boundary === false ? $cut : mb_substr($cut, 0, $boundary)).'…';
    }
}
