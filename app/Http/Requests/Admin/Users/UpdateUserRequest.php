<?php

namespace App\Http\Requests\Admin\Users;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    use ProfileValidationRules;

    public function authorize(): bool
    {
        $target = $this->route('user');

        return $target instanceof User && ($this->user()?->can('update', $target) ?? false);
    }

    /**
     * `updated_at` is the version the form was loaded with (optimistic locking).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'updated_at' => ['required', 'string', 'date'],
            ...$this->profileRules($target->id),
            // Which roles the actor may assign is decided by the action, under lock.
            'role' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function role(): ?string
    {
        return $this->filled('role') ? $this->string('role')->toString() : null;
    }

    public function expectedUpdatedAt(): string
    {
        return $this->string('updated_at')->toString();
    }
}
