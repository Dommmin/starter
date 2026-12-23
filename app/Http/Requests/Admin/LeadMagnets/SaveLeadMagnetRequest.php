<?php

namespace App\Http\Requests\Admin\LeadMagnets;

use App\Http\Requests\Admin\Pages\PageTranslationRules;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\PageTranslation;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A material needs all three texts in the default public locale; another
 * locale has either all of them or none. The file comes from the library
 * and is not an image, the cover is an image.
 */
class SaveLeadMagnetRequest extends FormRequest
{
    /** Longest value of each translated field. */
    public const array FIELDS = ['title' => 120, 'description' => 400, 'cta_label' => 60];

    public function authorize(): bool
    {
        $magnet = $this->route('leadMagnet');

        return $magnet instanceof LeadMagnet
            ? ($this->user()?->can('update', $magnet) ?? false)
            : ($this->user()?->can('create', LeadMagnet::class) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $localization = app(LocalizationConfig::class);
        $locales = $localization->getPublicLocales();
        $magnet = $this->route('leadMagnet');

        /** @var array<string, list<mixed>> $rules */
        $rules = [
            'updated_at' => ['nullable', 'string', 'date'],
            'slug' => [
                'required',
                'string',
                'max:120',
                'regex:'.PageTranslationRules::SLUG_PATTERN,
                Rule::unique('lead_magnets', 'slug')->ignore($magnet instanceof LeadMagnet ? $magnet->id : null),
                $this->pageSlugIsFree(),
            ],
            'content' => ['required', 'array:'.implode(',', $locales)],
            'media_asset_id' => [
                'required',
                'integer',
                Rule::exists('media_assets', 'id')->where(
                    fn (Builder $query): Builder => $query->whereNotIn('mime', MediaAsset::IMAGE_MIMES),
                ),
                OfferedTargets::media($this->user(), $magnet instanceof LeadMagnet ? array_filter([$magnet->media_asset_id]) : [])->rule(),
            ],
            'cover_media_id' => [
                'nullable',
                'integer',
                Rule::exists('media_assets', 'id')->where(
                    fn (Builder $query): Builder => $query->whereIn('mime', MediaAsset::IMAGE_MIMES),
                ),
                OfferedTargets::media($this->user(), $magnet instanceof LeadMagnet ? array_filter([$magnet->cover_media_id]) : [])->rule(),
            ],
            'enabled' => ['required', 'boolean'],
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
                    // Only the description is a paragraph and may span lines.
                    $field === 'description' ? 'not_regex:/(?![\\r\\n\\t])\\p{Cc}/u' : 'not_regex:/\\p{Cc}/u',
                ];
            }
        }

        return $rules;
    }

    /**
     * @return array{slug: string, content: array<string, array<string, string>>, media_asset_id: int, cover_media_id: int|null, enabled: bool}
     */
    public function magnetAttributes(): array
    {
        /** @var array<string, array<string, string|null>> $submitted */
        $submitted = $this->validated('content');
        $content = [];

        foreach ($submitted as $locale => $texts) {
            if (filled($texts['title'] ?? null)) {
                $content[$locale] = array_map(fn (?string $value): string => (string) $value, array_intersect_key($texts, self::FIELDS));
            }
        }

        $cover = $this->validated('cover_media_id');

        return [
            'slug' => (string) $this->validated('slug'),
            'content' => $content,
            'media_asset_id' => (int) $this->validated('media_asset_id'),
            'cover_media_id' => $cover === null ? null : (int) $cover,
            'enabled' => $this->boolean('enabled'),
        ];
    }

    public function expectedUpdatedAt(): ?string
    {
        $updatedAt = $this->validated('updated_at');

        return is_string($updatedAt) ? $updatedAt : null;
    }

    /**
     * The address of the material page cannot be an address a page already
     * answers at.
     */
    private function pageSlugIsFree(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && PageTranslation::query()->where('slug', $value)->exists()) {
                $fail(__('admin.leadMagnets.validation.slugTakenByPage'));
            }
        };
    }
}
