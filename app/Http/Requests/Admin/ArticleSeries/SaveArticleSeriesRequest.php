<?php

namespace App\Http\Requests\Admin\ArticleSeries;

use App\Models\ArticleSeries;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create or rename a series. The name is required in the default public
 * locale.
 */
class SaveArticleSeriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $series = $this->route('series');

        return $series instanceof ArticleSeries
            ? ($this->user()?->can('update', $series) ?? false)
            : ($this->user()?->can('create', ArticleSeries::class) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $localization = app(LocalizationConfig::class);
        $locales = $localization->getPublicLocales();

        $rules = [
            'updated_at' => ['nullable', 'string', 'date'],
            'name' => ['required', 'array:'.implode(',', $locales)],
        ];

        foreach ($locales as $locale) {
            $rules["name.{$locale}"] = [$locale === $localization->getPublicDefault() ? 'required' : 'nullable', 'string', 'max:120', 'not_regex:/\\p{Cc}/u'];
        }

        return $rules;
    }

    public function expectedUpdatedAt(): ?string
    {
        $updatedAt = $this->validated('updated_at');

        return is_string($updatedAt) ? $updatedAt : null;
    }

    /**
     * The non-empty, trimmed names keyed by locale.
     *
     * @return array<string, string>
     */
    public function seriesName(): array
    {
        /** @var array<string, string|null> $name */
        $name = $this->validated('name');

        return array_filter(
            array_map(fn (?string $value): string => trim((string) $value), $name),
            fn (string $value): bool => $value !== '',
        );
    }
}
