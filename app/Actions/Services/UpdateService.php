<?php

namespace App\Actions\Services;

use App\Actions\Content\SyncTranslations;
use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a service with optimistic locking on `updated_at`.
 */
class UpdateService
{
    public function __construct(private readonly SyncTranslations $syncTranslations) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null leaves the stored ones.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Service $service, array $attributes, string $expectedUpdatedAt, ?array $translations = null): Service
    {
        return DB::transaction(function () use ($service, $attributes, $expectedUpdatedAt, $translations): Service {
            $locked = Service::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.services.conflict'),
                ]);
            }

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            return $locked;
        });
    }
}
