<?php

namespace App\Actions\Services;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\RedirectRenamedSlugs;
use App\Actions\Content\SyncTranslations;
use App\Enums\AuditAction;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Support\Audit\AuditChanges;
use App\Support\Services\ServiceSlugs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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
    public const array AUDITED_FIELDS = ['name', 'slug', 'published', 'seo_title', 'noindex', 'cover_media_id', 'og_image_media_id'];

    /**
     * Fields whose content never reaches the audit log; only the fact of a
     * change is recorded.
     *
     * @var list<string>
     */
    public const array REDACTED_FIELDS = ['description', 'body', 'seo_description'];

    /**
     * The same for the fields of a translation, audited as `locale.field`.
     *
     * @var list<string>
     */
    public const array TRANSLATION_AUDITED_FIELDS = ['name', 'slug', 'seo_title', 'noindex'];

    /**
     * @var list<string>
     */
    public const array TRANSLATION_REDACTED_FIELDS = ['description', 'body', 'seo_description'];

    public function __construct(
        private readonly SyncTranslations $syncTranslations,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
        private readonly ServiceSlugs $serviceSlugs,
        private readonly RecordAuditEvent $audit,
        private readonly ContentSnapshots $snapshots,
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

            $previous = $this->snapshots->capture($locked);

            $slugsBefore = $locked->published ? $this->serviceSlugs->of($locked) : [];
            $old = AuditChanges::values($locked, self::AUDITED_FIELDS, self::REDACTED_FIELDS);
            $oldTranslations = AuditChanges::translationValues(
                $this->storedTranslations($locked),
                self::TRANSLATION_AUDITED_FIELDS,
                self::TRANSLATION_REDACTED_FIELDS,
            );

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            if ($this->snapshots->capture($locked) != $previous) {
                $this->snapshots->record($locked, $actor?->id, $previous);
            }

            if ($actor !== null) {
                $this->redirectRenamedSlugs->handle('services.show', $slugsBefore, $this->serviceSlugs->of($locked), $actor);

                $changes = [
                    ...AuditChanges::updated($locked, $old, self::AUDITED_FIELDS, self::REDACTED_FIELDS),
                    ...AuditChanges::translationsUpdated(
                        $this->storedTranslations($locked),
                        $oldTranslations,
                        self::TRANSLATION_AUDITED_FIELDS,
                        self::TRANSLATION_REDACTED_FIELDS,
                    ),
                ];

                if ($changes !== []) {
                    $this->audit->handle(AuditAction::ServiceUpdated, $locked, $actor, $changes);
                }
            }

            return $locked;
        });
    }

    /**
     * @return Collection<int, ServiceTranslation>
     */
    private function storedTranslations(Service $service): Collection
    {
        return $service->translations()->orderBy('locale')->get();
    }
}
