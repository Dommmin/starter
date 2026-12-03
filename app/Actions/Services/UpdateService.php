<?php

namespace App\Actions\Services;

use App\Models\Service;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a service with optimistic locking on `updated_at`.
 */
class UpdateService
{
    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Service $service, array $attributes, string $expectedUpdatedAt): Service
    {
        return DB::transaction(function () use ($service, $attributes, $expectedUpdatedAt): Service {
            $locked = Service::query()->whereKey($service->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.services.conflict'),
                ]);
            }

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();

            return $locked;
        });
    }
}
