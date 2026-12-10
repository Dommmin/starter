<?php

namespace App\Http\Requests\Admin\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class ReorderProjectsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reorder', Project::class) ?? false;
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
