<?php

namespace App\Http\Requests\Admin\Services;

use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    /**
     * The route checks `update`; the request repeats it so it stays safe
     * when reused elsewhere.
     */
    public function authorize(): bool
    {
        $service = $this->route('service');

        return $service instanceof Service && ($this->user()?->can('update', $service) ?? false);
    }

    /**
     * Blank optional number, date, relation and image inputs mean "no value".
     * A blank slug is derived from the title.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(StoreServiceRequest::blankOptionalInputsAsNull($this->all()));
        $this->merge(StoreServiceRequest::defaultSlug($this->all()));
    }

    /**
     * `updated_at` is the version the form was loaded with (optimistic locking).
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $record = $this->route('service');

        return [
            'updated_at' => ['required', 'string', 'date'],
            ...StoreServiceRequest::fieldRules($record instanceof Service ? $record : null),
        ];
    }

    /**
     * Validated field values without the version, ready to be stored.
     *
     * @return array<string, mixed>
     */
    public function fieldValues(): array
    {
        return $this->safe()->except(['updated_at']);
    }

    public function expectedUpdatedAt(): string
    {
        return $this->string('updated_at')->toString();
    }
}
