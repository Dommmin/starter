<?php

namespace App\Repositories\Content;

use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Database\Eloquent\Builder;

/**
 * Named read queries of the public service catalog.
 */
class ServiceRepository
{
    public function __construct(
        private readonly LocalizationConfig $config,
    ) {}

    /**
     * Published services in the manual order, newest first within a position,
     * with covers (and translations) loaded. The default language is read from
     * the record; another language yields only the translations that exist in
     * it (no fallback).
     *
     * @return Builder<Service>|Builder<ServiceTranslation>
     */
    public function published(string $locale): Builder
    {
        if ($locale === $this->config->getPublicDefault()) {
            return Service::query()->where('published', true)->with('cover')->orderBy('position')->latest('id');
        }

        return ServiceTranslation::query()
            ->where('locale', $locale)
            ->whereHas('service', fn ($query) => $query->where('published', true))
            ->with('service.cover')
            ->orderBy(Service::query()->select('position')->whereColumn('services.id', 'service_translations.service_id'))
            ->latest('service_id');
    }
}
