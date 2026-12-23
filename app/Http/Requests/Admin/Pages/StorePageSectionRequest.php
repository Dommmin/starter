<?php

namespace App\Http\Requests\Admin\Pages;

use App\Enums\HomeSectionType;
use App\Models\Page;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePageSectionRequest extends FormRequest
{
    /**
     * The route checks `update`; a published language also needs `publish`.
     */
    public function authorize(): bool
    {
        $page = $this->route('page');
        $locale = $this->input('locale');

        return $page instanceof Page
            && ($this->user()?->can('updateContent', [$page, is_string($locale) ? $locale : null]) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(LocalizationConfig $localization): array
    {
        return [
            'locale' => ['required', 'string', Rule::in($localization->getPublicLocales())],
            'type' => ['required', 'string', Rule::enum(HomeSectionType::class)->only(HomeSectionType::available())],
        ];
    }
}
