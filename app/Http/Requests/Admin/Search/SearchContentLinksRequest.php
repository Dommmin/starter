<?php

namespace App\Http\Requests\Admin\Search;

use App\Services\Localization\LocalizationConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Term and language of the link search in the rich text editor. Panel access
 * is checked by the route middleware; only published content is searched.
 */
class SearchContentLinksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(LocalizationConfig $config): array
    {
        return [
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'locale' => ['required', 'string', Rule::in($config->getPublicLocales())],
        ];
    }

    public function term(): string
    {
        return trim($this->string('q')->toString());
    }
}
