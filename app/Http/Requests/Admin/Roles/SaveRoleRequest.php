<?php

namespace App\Http\Requests\Admin\Roles;

use Illuminate\Foundation\Http\FormRequest;
use Spatie\Permission\Models\Role;

/**
 * Shape of the role form. The rules of the name and the permissions live in
 * SaveRole, which checks them under its lock.
 */
class SaveRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            ? ($this->user()?->can('update', $role) ?? false)
            : ($this->user()?->can('create', Role::class) ?? false);
    }

    /**
     * `version` is the version the form was loaded with (optimistic locking).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'permissions' => ['present', 'array', 'list', 'max:1000'],
            'permissions.*' => ['required', 'string', 'max:255'],
            ...($this->route('role') === null ? [] : ['version' => ['required', 'string']]),
        ];
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        /** @var list<string> $permissions */
        $permissions = $this->validated('permissions');

        return $permissions;
    }

    public function expectedVersion(): ?string
    {
        return $this->route('role') === null ? null : $this->string('version')->toString();
    }
}
