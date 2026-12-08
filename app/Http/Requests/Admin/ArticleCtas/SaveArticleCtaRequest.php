<?php

namespace App\Http\Requests\Admin\ArticleCtas;

use App\Http\Requests\Admin\Settings\UpdateSiteSettingsRequest;
use App\Models\ArticleCta;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A box needs all four texts in the default public locale; another locale
 * has either all of them or none.
 */
class SaveArticleCtaRequest extends FormRequest
{
    /** Longest value of each translated field. */
    public const array FIELDS = ['title' => 120, 'text' => 400, 'button_label' => 60, 'url' => 2048];

    public function authorize(): bool
    {
        $cta = $this->route('cta');

        return $cta instanceof ArticleCta
            ? ($this->user()?->can('update', $cta) ?? false)
            : ($this->user()?->can('create', ArticleCta::class) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $localization = app(LocalizationConfig::class);
        $locales = $localization->getPublicLocales();

        /** @var array<string, list<mixed>> $rules */
        $rules = [
            'updated_at' => ['nullable', 'string', 'date'],
            'content' => ['required', 'array:'.implode(',', $locales)],
            'tag_ids' => ['present', 'array', 'list', 'max:50'],
            'tag_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')],
            'enabled' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:999'],
        ];

        foreach ($locales as $locale) {
            foreach (self::FIELDS as $field => $max) {
                $others = array_map(
                    fn (string $other): string => "content.{$locale}.{$other}",
                    array_diff(array_keys(self::FIELDS), [$field]),
                );

                $rules["content.{$locale}.{$field}"] = [
                    $locale === $localization->getPublicDefault() ? 'required' : 'required_with:'.implode(',', $others),
                    'nullable',
                    'string',
                    "max:{$max}",
                    // Only the text is a paragraph and may span lines.
                    $field === 'text' ? 'not_regex:/(?![\\r\\n\\t])\\p{Cc}/u' : 'not_regex:/\\p{Cc}/u',
                    ...($field === 'url' ? ['regex:'.UpdateSiteSettingsRequest::PUBLIC_LINK] : []),
                ];
            }
        }

        return $rules;
    }

    /**
     * @return array{content: array<string, array<string, string>>, is_default: bool, enabled: bool, sort_order: int}
     */
    public function ctaAttributes(): array
    {
        /** @var array<string, array<string, string|null>> $submitted */
        $submitted = $this->validated('content');
        $content = [];

        foreach ($submitted as $locale => $texts) {
            if (filled($texts['title'] ?? null)) {
                $content[$locale] = array_map(fn (?string $value): string => (string) $value, array_intersect_key($texts, self::FIELDS));
            }
        }

        return [
            'content' => $content,
            'is_default' => $this->boolean('is_default'),
            'enabled' => $this->boolean('enabled'),
            'sort_order' => $this->integer('sort_order'),
        ];
    }

    /**
     * @return list<int>
     */
    public function tagIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('tag_ids');

        return array_map(intval(...), $ids);
    }

    public function expectedUpdatedAt(): ?string
    {
        $updatedAt = $this->validated('updated_at');

        return is_string($updatedAt) ? $updatedAt : null;
    }
}
