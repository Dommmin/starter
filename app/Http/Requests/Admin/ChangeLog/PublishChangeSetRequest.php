<?php

namespace App\Http\Requests\Admin\ChangeLog;

use App\Models\ChangeSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class PublishChangeSetRequest extends FormRequest
{
    /**
     * Only the author of the set may publish it.
     */
    public function authorize(): bool
    {
        $set = $this->route('changeSet');
        $user = $this->user();

        return $set instanceof ChangeSet && $user !== null && Gate::forUser($user)->allows('publish', $set);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'enable_home_sections' => ['sometimes', 'array', 'list', 'max:50'],
            'enable_home_sections.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * Ids of the existing home sections the person ticked on the card.
     *
     * @return list<int>
     */
    public function homeSectionIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('enable_home_sections', [])));
    }
}
