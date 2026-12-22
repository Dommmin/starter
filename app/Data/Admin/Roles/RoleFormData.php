<?php

namespace App\Data\Admin\Roles;

use App\Enums\UserRole;
use App\Support\Permissions\PermissionCatalog;
use Spatie\LaravelData\Data;
use Spatie\Permission\Models\Role;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The role on the edit screen. `version` must be sent back on update for
 * optimistic locking.
 */
#[TypeScript]
class RoleFormData extends Data
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $builtIn,
        public int $usersCount,
        public array $permissions,
        public string $version,
    ) {}

    public static function fromRole(Role $role, PermissionCatalog $catalog): self
    {
        return new self(
            id: (int) $role->getKey(),
            name: $role->name,
            builtIn: UserRole::tryFrom($role->name) !== null,
            usersCount: $role->users()->count(),
            permissions: $catalog->of($role),
            version: self::versionOf($role),
        );
    }

    /**
     * A fingerprint of what the form edits. A timestamp would miss a change of
     * the permissions alone and two saves within one second.
     */
    public static function versionOf(Role $role): string
    {
        $permissions = $role->permissions->pluck('name')->sort()->values()->all();

        return hash('sha256', json_encode([$role->name, $permissions], JSON_THROW_ON_ERROR));
    }
}
