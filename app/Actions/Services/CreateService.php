<?php

namespace App\Actions\Services;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\SyncTranslations;
use App\Enums\AuditAction;
use App\Models\Service;
use App\Models\User;
use App\Support\Audit\AuditChanges;
use Illuminate\Support\Facades\DB;

/**
 * Create a service with its other-language versions, recording
 * `service.created` in the same transaction.
 */
class CreateService
{
    public function __construct(
        private readonly SyncTranslations $syncTranslations,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null stores none.
     */
    public function handle(array $attributes, ?array $translations, User $actor): Service
    {
        return DB::transaction(function () use ($attributes, $translations, $actor): Service {
            $service = Service::query()->create($attributes);
            $this->syncTranslations->handle($service->translations(), $translations ?? []);

            $this->audit->handle(AuditAction::ServiceCreated, $service, $actor, [
                ...AuditChanges::created($service, UpdateService::AUDITED_FIELDS, UpdateService::REDACTED_FIELDS),
                ...AuditChanges::translationsCreated(
                    $service->translations()->orderBy('locale')->get(),
                    UpdateService::TRANSLATION_AUDITED_FIELDS,
                    UpdateService::TRANSLATION_REDACTED_FIELDS,
                ),
            ]);

            return $service;
        });
    }
}
