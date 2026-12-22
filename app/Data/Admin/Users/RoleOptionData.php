<?php

namespace App\Data\Admin\Users;

use App\Support\Permissions\RoleLabel;
use Spatie\LaravelData\Data;
use Spatie\Permission\Models\Role;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A role in a select or a filter; `value` is its exact name.
 */
#[TypeScript]
class RoleOptionData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}

    public static function of(Role $role): self
    {
        return self::named($role->name);
    }

    public static function named(string $name): self
    {
        return new self($name, RoleLabel::of($name));
    }
}
