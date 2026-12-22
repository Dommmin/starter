<?php

namespace App\Http\Requests\Admin\Users;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    use ProfileValidationRules;

    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * An empty role (converted to null) creates an account without panel access.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            // Which roles the actor may assign is decided by the action, under lock.
            'role' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function role(): ?string
    {
        return $this->filled('role') ? $this->string('role')->toString() : null;
    }
}
