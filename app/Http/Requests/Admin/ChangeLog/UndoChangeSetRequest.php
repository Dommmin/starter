<?php

namespace App\Http\Requests\Admin\ChangeLog;

use App\Models\ChangeSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UndoChangeSetRequest extends FormRequest
{
    /**
     * Authorization is enforced in the controller (the `undo` ability of
     * the set); this request only validates input.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * `force` lists entries of this set only: the person accepted that the
     * step overwrites a newer change of the record.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $set = $this->route('changeSet');
        $ids = $set instanceof ChangeSet ? $set->entries()->pluck('id')->all() : [];

        return [
            'force' => ['sometimes', 'array', 'list'],
            'force.*' => ['integer', Rule::in($ids)],
        ];
    }

    /**
     * Ids of the entries whose conflict the person accepted.
     *
     * @return list<int>
     */
    public function forceEntryIds(): array
    {
        return array_map(intval(...), $this->validated('force', []));
    }
}
