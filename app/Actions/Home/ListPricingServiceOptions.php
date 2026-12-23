<?php

namespace App\Actions\Home;

use App\Data\Listing\RecordOptionData;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;

/**
 * Services a `pricing` item of a language can link to: every service in the
 * default language, otherwise the ones translated to it. Drafts are listed
 * too; the public page links to them once published.
 */
class ListPricingServiceOptions
{
    public function __construct(private readonly LocalizationConfig $config) {}

    /**
     * @param  OfferedTargets<Service>  $offered
     * @return list<RecordOptionData>
     */
    public function handle(string $locale, OfferedTargets $offered): array
    {
        $names = $locale === $this->config->getPublicDefault()
            ? $offered->query()->orderBy('name')->orderBy('id')->limit(RecordOptionData::LIMIT)->pluck('name', 'id')
            : ServiceTranslation::query()->where('locale', $locale)->whereIn('service_id', $offered->query()->select('id'))->orderBy('name')->orderBy('service_id')->limit(RecordOptionData::LIMIT)->pluck('name', 'service_id');

        $options = [];
        foreach ($names as $id => $name) {
            $options[] = new RecordOptionData(id: (int) $id, label: (string) $name);
        }

        return $options;
    }
}
