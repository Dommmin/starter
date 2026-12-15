<?php

namespace App\Actions\Home;

use App\Data\Listing\RecordOptionData;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Services\Localization\LocalizationConfig;

/**
 * Projects an editor can show in a `portfolio` section of a language: every
 * project in the default language, otherwise the ones translated to it.
 * Drafts are listed too; the public page shows them once published.
 */
class ListPortfolioProjectOptions
{
    public function __construct(private readonly LocalizationConfig $config) {}

    /**
     * @return list<RecordOptionData>
     */
    public function handle(string $locale): array
    {
        $names = $locale === $this->config->getPublicDefault()
            ? Project::query()->orderBy('name')->orderBy('id')->limit(RecordOptionData::LIMIT)->pluck('name', 'id')
            : ProjectTranslation::query()->where('locale', $locale)->orderBy('name')->orderBy('project_id')->limit(RecordOptionData::LIMIT)->pluck('name', 'project_id');

        $options = [];
        foreach ($names as $id => $name) {
            $options[] = new RecordOptionData(id: (int) $id, label: (string) $name);
        }

        return $options;
    }
}
