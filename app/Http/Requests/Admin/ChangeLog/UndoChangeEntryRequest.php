<?php

namespace App\Http\Requests\Admin\ChangeLog;

use App\Models\ChangeEntry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UndoChangeEntryRequest extends FormRequest
{
    /**
     * Only the author of the set the step belongs to may undo it; a foreign
     * user is refused before the input is looked at.
     */
    public function authorize(): bool
    {
        $entry = $this->route('changeEntry');
        $user = $this->user();
        $set = $entry instanceof ChangeEntry ? $entry->changeSet()->first() : null;

        return $user !== null && $set !== null && Gate::forUser($user)->allows('undo', $set);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'force' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * True when the person accepted that the step overwrites a newer change
     * of the record.
     */
    public function force(): bool
    {
        return (bool) $this->validated('force', false);
    }
}
