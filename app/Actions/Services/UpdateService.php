<?php

namespace App\Actions\Services;

use App\Actions\Content\RedirectRenamedSlugs;
use App\Actions\Content\SyncTranslations;
use App\Models\Service;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a service with optimistic locking on `updated_at`.
 */
class UpdateService
{
    public function __construct(
        private readonly SyncTranslations $syncTranslations,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
        private readonly LocalizationConfig $config,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null leaves the stored ones.
     * @param  User|null  $actor  Who renamed it; with an actor, old public addresses of a published record redirect to the new ones.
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

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            if ($actor !== null) {
                $this->redirectRenamedSlugs->handle('services.show', $slugsBefore, $this->slugs($locked), $actor);
            }

            return $locked;
        });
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
