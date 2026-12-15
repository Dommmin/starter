<?php

namespace App\Http\Requests\Admin\Projects;

use App\Data\Listing\RecordOptionData;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Rules\DamImage;
use App\Rules\RichTextDocument;
use App\Services\Content\RichTextRenderer;
use App\Support\Content\CatalogSeo;
use App\Support\Content\CatalogTranslationInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /** Text fields of a translation besides the slug. */
    public const array TRANSLATED_FIELDS = ['name', 'problem', 'solution', 'outcome'];

    /**
     * The route checks `create`; the request repeats it so it stays safe
     * when reused elsewhere.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Project::class) ?? false;
    }

    /**
     * Blank optional number, date, relation and image inputs mean "no value".
     * A blank slug is derived from the title.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(self::blankOptionalInputsAsNull($this->all()));
        $this->merge(self::defaultSlug($this->all()));

        if ($this->has('translations')) {
            $this->merge(['translations' => CatalogTranslationInput::normalize($this->input('translations'), self::TRANSLATED_FIELDS)]);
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
        return self::sanitizeBody($this->safe()->except(['service_ids', 'translations']));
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

        return array_map(self::sanitizeBody(...), $translations);
    }

    /**
     * Reduce a rich text body to the closed schema before it is stored
     * (validation already rejected unknown nodes and unsafe links).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function sanitizeBody(array $values): array
    {
        if (is_array($values['body'] ?? null)) {
            $values['body'] = app(RichTextRenderer::class)->sanitize($values['body']);
        }

        return $values;
    }

    /**
     * Rules of the other-language versions (one block per public language
     * besides the default one).
     *
     * @return array<string, list<mixed>>
     */
    public static function translationRules(?Project $project): array
    {
        return CatalogTranslationInput::rules(ProjectTranslation::class, 'project_id', [
            'name' => ['required', 'string', 'max:255'],
            'problem' => ['nullable', 'string', 'max:20000'],
            'solution' => ['nullable', 'string', 'max:20000'],
            'outcome' => ['nullable', 'string', 'max:20000'],
            'body' => ['nullable', 'array', new RichTextDocument(app(RichTextRenderer::class))],
            ...CatalogSeo::languageRules(),
        ], $project?->id);
    }

    /**
     * Related ids per belongsToMany relation, ready for `sync()`.
     *
     * @return array{services: list<int>}
     */
    public function relationIds(): array
    {
        return self::relationIdsFrom($this->validated());
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{services: list<int>}
     */
    public static function relationIdsFrom(array $validated): array
    {
        return [
            'services' => self::ids($validated['service_ids'] ?? []),
        ];
    }

    /**
     * @return list<int>
     */
    private static function ids(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(intval(...), $value)) : [];
    }

    /**
     * Validation of the editable fields, shared with UpdateProjectRequest.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(?Project $project = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'problem' => ['nullable', 'string', 'max:20000'],
            'solution' => ['nullable', 'string', 'max:20000'],
            'outcome' => ['nullable', 'string', 'max:20000'],
            'body' => ['nullable', 'array', new RichTextDocument(app(RichTextRenderer::class))],
            'cover_media_id' => ['nullable', 'integer', new DamImage],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(Project::class, 'slug')->ignore($project)],
            'published' => ['required', 'boolean'],
            ...CatalogSeo::fieldRules(),
            'service_ids' => ['nullable', 'array', 'list', 'max:'.RecordOptionData::LIMIT],
            'service_ids.*' => ['integer', 'distinct', Rule::exists(Service::class, 'id')],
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
