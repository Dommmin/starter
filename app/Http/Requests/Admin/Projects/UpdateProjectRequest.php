<?php

namespace App\Http\Requests\Admin\Projects;

use App\Models\Project;
use App\Support\Content\CatalogBody;
use App\Support\Content\CatalogTranslationInput;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProjectRequest extends FormRequest
{
    /**
     * The route checks `update`; the request repeats it so it stays safe
     * when reused elsewhere.
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project && ($this->user()?->can('update', $project) ?? false);
    }

    /**
     * Blank optional number, date, relation and image inputs mean "no value".
     * A blank slug is derived from the title.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(StoreProjectRequest::blankOptionalInputsAsNull($this->all()));
        $this->merge(StoreProjectRequest::defaultSlug($this->all()));

        if ($this->has('translations')) {
            $this->merge(['translations' => CatalogTranslationInput::normalize($this->input('translations'), StoreProjectRequest::TRANSLATED_FIELDS)]);
        }
    }

    /**
     * `updated_at` is the version the form was loaded with (optimistic locking).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $record = $this->route('project');

        return [
            'updated_at' => ['required', 'string', 'date'],
            ...StoreProjectRequest::fieldRules($record instanceof Project ? $record : null),
            'service_ids.*' => StoreProjectRequest::serviceRules($this->user(), $record instanceof Project ? $record : null),
            ...StoreProjectRequest::translationRules($record instanceof Project ? $record : null),
        ];
    }

    /**
     * Validated field values without the version, ready to be stored.
     *
     * @return array<string, mixed>
     */
    public function fieldValues(): array
    {
        return CatalogBody::sanitize($this->safe()->except(['updated_at', 'service_ids', 'translations']));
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
     * Related ids per belongsToMany relation, ready for `sync()`.
     *
     * @return array{services: list<int>}
     */
    public function relationIds(): array
    {
        return StoreProjectRequest::relationIdsFrom($this->validated());
    }

    public function expectedUpdatedAt(): string
    {
        return $this->string('updated_at')->toString();
    }
}
