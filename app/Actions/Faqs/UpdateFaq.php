<?php

namespace App\Actions\Faqs;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\Faq;
use App\Models\User;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a faq with optimistic locking on `updated_at`. A cleared position
 * moves the faq to the end of the shared order of all languages. With an
 * actor, the changed fields are audited as `faq.updated` in the same
 * transaction.
 */
class UpdateFaq
{
    /**
     * Fields whose old and new values are stored in the audit log (all of
     * them are editor-visible, non-sensitive values).
     *
     * @var list<string>
     */
    public const array AUDITED_FIELDS = ['question', 'published'];

    /**
     * Fields whose content never reaches the audit log; only the fact of a
     * change is recorded.
     *
     * @var list<string>
     */
    public const array REDACTED_FIELDS = ['answer'];

    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  User|null  $actor  Who changed it; null for imports and system processes, which are not audited here.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Faq $faq, array $attributes, string $expectedUpdatedAt, ?User $actor = null): Faq
    {
        return DB::transaction(function () use ($faq, $attributes, $expectedUpdatedAt, $actor): Faq {
            $locked = Faq::query()->whereKey($faq->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.faqs.conflict'),
                ]);
            }

            if (array_key_exists('position', $attributes) && $attributes['position'] === null) {
                $attributes['position'] = CreateFaq::nextPosition();
            }

            $old = self::values($locked);

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($actor !== null) {
                $changes = self::changes($old, $locked);
                if ($changes !== []) {
                    $this->audit->handle(AuditAction::FaqUpdated, $locked, $actor, $changes);
                }
            }

            return $locked;
        });
    }

    /**
     * Changes of a created record: the values of the audited fields and the
     * fact that the redacted ones were filled.
     *
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function createdChanges(Faq $faq): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $changes[$field] = RecordAuditEvent::change(null, self::auditValue($faq, $field));
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($faq, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * Changes of a deleted record: the values the audited fields held and the
     * fact that the redacted ones held content.
     *
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    public static function deletedChanges(Faq $faq): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $changes[$field] = RecordAuditEvent::change(self::auditValue($faq, $field), null);
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($faq, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * Scalar audit value of a field (enums as their value).
     */
    public static function auditValue(Faq $faq, string $field): mixed
    {
        $value = $faq->getAttribute($field);

        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /**
     * Audit values of every audited and redacted field, as stored.
     *
     * @return array<string, mixed>
     */
    private static function values(Faq $faq): array
    {
        $values = [];
        foreach ([...self::AUDITED_FIELDS, ...self::REDACTED_FIELDS] as $field) {
            $values[$field] = self::auditValue($faq, $field);
        }

        return $values;
    }

    /**
     * Changes between the stored values and the filled-in ones; the content
     * of a redacted field is never part of it.
     *
     * @param  array<string, mixed>  $old
     * @return array<string, array{old?: mixed, new?: mixed, redacted?: bool}>
     */
    private static function changes(array $old, Faq $faq): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $new = self::auditValue($faq, $field);
            if ($new !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::change($old[$field], $new);
            }
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($faq, $field) !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }
}
