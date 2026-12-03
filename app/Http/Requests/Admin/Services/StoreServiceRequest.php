<?php

namespace App\Http\Requests\Admin\Services;

use App\Models\Service;
use App\Rules\DamImage;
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
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }

    /**
     * Validated field values ready to be stored.
     *
     * @return array<string, mixed>
     */
    public function fieldValues(): array
    {
        return $this->validated();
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
            'cover_media_id' => ['nullable', 'integer', new DamImage],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique(Service::class, 'slug')->ignore($service)],
            'published' => ['required', 'boolean'],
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
        foreach (['cover_media_id'] as $name) {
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
