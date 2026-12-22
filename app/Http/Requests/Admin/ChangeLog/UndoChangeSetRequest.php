<?php

namespace App\Http\Requests\Admin\ChangeLog;

use App\Enums\ChangeSetStatus;
use App\Models\ChangeSet;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UndoChangeSetRequest extends FormRequest
{
    /**
     * Only the author of the set may undo it; a foreign user is refused
     * before the input is looked at.
     */
    public function authorize(): bool
    {
        $set = $this->route('changeSet');
        $user = $this->user();

        return $set instanceof ChangeSet && $user !== null && Gate::forUser($user)->allows('undo', $set);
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
     * Only a published set is undone as a whole: the drafts of an open set
     * are thrown away with "discard", not undone.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $set = $this->route('changeSet');

                if ($set instanceof ChangeSet && $set->status !== ChangeSetStatus::Published) {
                    $validator->errors()->add('set', __('admin.assistant.chat.set.undoSetNotPublished'));
                }
            },
        ];
    }

    /**
     * Ids of the entries whose conflict the person accepted.
     *
     * @return list<int>
     */
    public function forceEntryIds(): array
    {
        return array_values(array_map(intval(...), $this->validated('force', [])));
    }
}
