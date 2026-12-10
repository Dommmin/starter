<?php

namespace App\Http\Requests\Admin\Services;

use App\Models\Service;
use Illuminate\Foundation\Http\FormRequest;

class ReorderServicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reorder', Service::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array'],
            'ids.*' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return array_values(array_map(intval(...), (array) $this->validated('ids')));
    }
}
