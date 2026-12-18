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
            $changes[$field] = RecordAuditEvent::change(null, self::value($model, $field));
        }
        foreach ($redactedFields as $field) {
            if (self::value($model, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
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
            if ($new !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::change($old[$field], $new);
            }
        }
        foreach ($redactedFields as $field) {
            if (self::value($model, $field) !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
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
}
