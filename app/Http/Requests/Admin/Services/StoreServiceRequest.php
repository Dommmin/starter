<?php

namespace App\Http\Requests\Admin\Services;

use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Rules\DamImage;
use App\Support\Content\CatalogBody;
use App\Support\Content\CatalogSeo;
use App\Support\Content\CatalogTranslationInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreServiceRequest extends FormRequest
{
    /**
     * The route checks `create`; the request repeats it so it stays safe
     * when reused elsewhere.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Service::class) ?? false;
    }

    /**
     * Blank optional number, date, relation and image inputs mean "no value".
     * A blank slug is derived from the title.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(self::blankOptionalInputsAsNull($this->all()));
        $this->merge(self::defaultSlug($this->all()));
        $this->mergeTranslations();
    }

    /**
     * A request without `translations` leaves the stored ones alone; one
     * with it makes them equal to the filled-in entries.
     */
    protected function mergeTranslations(): void
    {
        if ($this->has('translations')) {
            $this->merge(['translations' => CatalogTranslationInput::normalize($this->input('translations'), ['name', 'description'])]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [...self::fieldRules(), ...self::translationRules(null)];
    }

    /**
     * Validated field values ready to be stored.
     *
     * @return array<string, mixed>
     */
    public function fieldValues(): array
    {
        return CatalogBody::sanitize($this->safe()->except(['translations']));
    }

    /**
     * Validated translations by language code, or null when the request did
     * not send any (the stored ones stay).
     *
     * @return array<string, array<string, mixed>>|null
     */
    public function translationValues(): ?array
    {
        if (! $this->has('translations')) {
            return null;
        }

        /** @var array<string, array<string, mixed>> $translations */
        $translations = $this->validated('translations', []);

        return array_map(CatalogBody::sanitize(...), $translations);
    }

    /**
     * Rules of the other-language versions (one block per public language
     * besides the default one).
     *
     * @return array<string, list<mixed>>
     */
    public static function translationRules(?Service $service): array
    {
        return CatalogTranslationInput::rules(ServiceTranslation::class, 'service_id', [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'body' => CatalogBody::rules(),
            ...CatalogSeo::languageRules(),
        ], $service?->id);
    }

    /**
     * Validation of the editable fields, shared with UpdateServiceRequest.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(?Service $service = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:20000'],
            'body' => CatalogBody::rules(),
            'cover_media_id' => ['nullable', 'integer', new DamImage],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(Service::class, 'slug')->ignore($service)],
            'published' => ['required', 'boolean'],
            ...CatalogSeo::fieldRules(),
        ];
    }

    /**
     * Null for each optional number/date/relation/image input sent as a blank string.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, null>
     */
    public static function blankOptionalInputsAsNull(array $input): array
    {
        $blank = [];
        foreach (['cover_media_id', 'og_image_media_id'] as $name) {
            if (is_string($input[$name] ?? null) && trim($input[$name]) === '') {
                $blank[$name] = null;
            }
        }

        return $blank;
    }

    /**
     * The slug derived from the name when the slug input is blank.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public static function defaultSlug(array $input): array
    {
        $slug = $input['slug'] ?? null;
        if (is_string($slug) && trim($slug) !== '') {
            return [];
        }

        $title = $input['name'] ?? null;

        return is_string($title) ? ['slug' => Str::slug($title)] : [];
    }
}
