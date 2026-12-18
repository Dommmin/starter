<?php

namespace App\Actions\Services;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\RedirectRenamedSlugs;
use App\Actions\Content\SyncTranslations;
use App\Enums\AuditAction;
use App\Models\Service;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use BackedEnum;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a service with optimistic locking on `updated_at`.
 */
class UpdateService
{
    /**
     * Fields whose old and new values are stored in the audit log (all of
     * them are editor-visible, non-sensitive values).
     *
     * @var list<string>
     */
    public const array AUDITED_FIELDS = ['name', 'slug', 'published', 'seo_title', 'noindex'];

    /**
     * Fields whose content never reaches the audit log; only the fact of a
     * change is recorded.
     *
     * @var list<string>
     */
    public const array REDACTED_FIELDS = ['description', 'body', 'seo_description'];

    public function __construct(
        private readonly SyncTranslations $syncTranslations,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
        private readonly LocalizationConfig $config,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null leaves the stored ones.
     * @param  User|null  $actor  Who renamed it; with an actor, old public addresses of a published record redirect to the new ones and the changed fields are audited.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Service $service, array $attributes, string $expectedUpdatedAt, ?array $translations = null, ?User $actor = null): Service
    {
        return DB::transaction(function () use ($service, $attributes, $expectedUpdatedAt, $translations, $actor): Service {
            $locked = Service::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.services.conflict'),
                ]);
            }

            $slugsBefore = $locked->published ? $this->slugs($locked) : [];
            $old = self::values($locked);

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            if ($actor !== null) {
                $this->redirectRenamedSlugs->handle('services.show', $slugsBefore, $this->slugs($locked), $actor);

                $changes = self::changes($old, $locked);
                if ($changes !== []) {
                    $this->audit->handle(AuditAction::ServiceUpdated, $locked, $actor, $changes);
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
    public static function createdChanges(Service $service): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $changes[$field] = RecordAuditEvent::change(null, self::auditValue($service, $field));
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($service, $field) !== null) {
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
    public static function deletedChanges(Service $service): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $changes[$field] = RecordAuditEvent::change(self::auditValue($service, $field), null);
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($service, $field) !== null) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * Scalar audit value of a field (enums as their value).
     */
    public static function auditValue(Service $service, string $field): mixed
    {
        $value = $service->getAttribute($field);

        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /**
     * Audit values of every audited and redacted field, as stored.
     *
     * @return array<string, mixed>
     */
    private static function values(Service $service): array
    {
        $values = [];
        foreach ([...self::AUDITED_FIELDS, ...self::REDACTED_FIELDS] as $field) {
            $values[$field] = self::auditValue($service, $field);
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
    private static function changes(array $old, Service $service): array
    {
        $changes = [];
        foreach (self::AUDITED_FIELDS as $field) {
            $new = self::auditValue($service, $field);
            if ($new !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::change($old[$field], $new);
            }
        }
        foreach (self::REDACTED_FIELDS as $field) {
            if (self::auditValue($service, $field) !== $old[$field]) {
                $changes[$field] = RecordAuditEvent::redacted();
            }
        }

        return $changes;
    }

    /**
     * Public slug of each language the record exists in.
     *
     * @return array<string, string>
     */
    private function slugs(Service $service): array
    {
        /** @var array<string, string> $translated */
        $translated = $service->translations()->pluck('slug', 'locale')->all();

        return [$this->config->getPublicDefault() => $service->slug, ...$translated];
    }
}
