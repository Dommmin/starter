<?php

namespace App\Support\Audit;

use App\Actions\Audit\RecordAuditEvent;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Builds the `changes` payload of an audit entry for one record: the values
 * of the audited fields and only the fact of a change of the redacted ones,
 * whose content never leaves the record.
 */
final class AuditChanges
{
    /**
     * Values of the audited and redacted fields, to be captured before the
     * record is filled in and compared afterwards.
     *
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, mixed>
     */
    public static function values(Model $model, array $auditedFields, array $redactedFields): array
    {
        $values = [];
        foreach ([...$auditedFields, ...$redactedFields] as $field) {
            $values[$field] = self::value($model, $field);
        }

        return $values;
    }

    /**
     * The same values for every stored translation, keyed `locale.field`.
     *
     * @param  iterable<Model>  $translations
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, mixed>
     */
    public static function translationValues(iterable $translations, array $auditedFields, array $redactedFields): array
    {
        $values = [];
        foreach ($translations as $translation) {
            $locale = (string) $translation->getAttribute('locale');

            foreach ([...$auditedFields, ...$redactedFields] as $field) {
                $values["{$locale}.{$field}"] = self::value($translation, $field);
            }
        }

        return $values;
    }

    /**
     * Changes of a created record: the values of the audited fields and the
     * fact that the redacted ones were filled.
     *
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function created(Model $model, array $auditedFields, array $redactedFields): array
    {
        $changes = [];
        foreach ($auditedFields as $field) {
            $value = self::value($model, $field);

            if ($value !== null) {
                $changes[$field] = RecordAuditEvent::change(null, $value);
            }
        }
        foreach ($redactedFields as $field) {
            if (self::value($model, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * The same for the translations of a created record.
     *
     * @param  iterable<Model>  $translations
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function translationsCreated(iterable $translations, array $auditedFields, array $redactedFields): array
    {
        return self::translationsUpdated($translations, [], $auditedFields, $redactedFields);
    }

    /**
     * Changes between the values captured before the update and the current
     * ones; the content of a redacted field is never part of it.
     *
     * @param  array<string, mixed>  $old  Values from {@see self::values()}.
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function updated(Model $model, array $old, array $auditedFields, array $redactedFields): array
    {
        $changes = [];
        foreach ($auditedFields as $field) {
            $new = self::value($model, $field);
            if (self::differs($old[$field] ?? null, $new)) {
                $changes[$field] = RecordAuditEvent::change($old[$field] ?? null, $new);
            }
        }
        foreach ($redactedFields as $field) {
            if (self::differs($old[$field] ?? null, self::value($model, $field))) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * The same for the translations of an updated record: a language that was
     * added, removed or changed, keyed `locale.field`.
     *
     * @param  iterable<Model>  $translations
     * @param  array<string, mixed>  $old  Values from {@see self::translationValues()}.
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function translationsUpdated(iterable $translations, array $old, array $auditedFields, array $redactedFields): array
    {
        $new = self::translationValues($translations, $auditedFields, $redactedFields);
        $changes = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;

            if (! self::differs($before, $after)) {
                continue;
            }

            $field = substr((string) $key, (int) strrpos((string) $key, '.') + 1);

            $changes[$key] = in_array($field, $auditedFields, true)
                ? RecordAuditEvent::change($before, $after)
                : RecordAuditEvent::redacted();
        }

        return $changes;
    }

    /**
     * Changes of a deleted record: the values the audited fields held and the
     * fact that the redacted ones held content.
     *
     * @param  list<string>  $auditedFields
     * @param  list<string>  $redactedFields
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function deleted(Model $model, array $auditedFields, array $redactedFields): array
    {
        $changes = [];
        foreach ($auditedFields as $field) {
            $changes[$field] = RecordAuditEvent::change(self::value($model, $field), null);
        }
        foreach ($redactedFields as $field) {
            if (self::value($model, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * Scalar audit value of a field (enums as their value).
     */
    private static function value(Model $model, string $field): mixed
    {
        $value = $model->getAttribute($field);

        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /**
     * Whether two values differ: the one rule for "what counts as a change",
     * shared by the audit log and by the change log. A JSON column comes back
     * from the database and from the form with the keys in another order, so
     * arrays are compared after their keys are sorted; everything else
     * strictly.
     */
    public static function differs(mixed $before, mixed $after): bool
    {
        if (is_array($before) || is_array($after)) {
            return self::canonical($before) !== self::canonical($after);
        }

        return $before !== $after;
    }

    public static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $canonical = [];
        foreach ($value as $key => $item) {
            $canonical[$key] = self::canonical($item);
        }

        if (! array_is_list($canonical)) {
            ksort($canonical, SORT_STRING);
        }

        return $canonical;
    }
}
