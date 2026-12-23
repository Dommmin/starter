<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One role of the list. `label` is the translated name of a built-in role.
 */
#[TypeScript]
class RoleRowData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $label,
        public bool $builtIn,
        public int $usersCount,
        public RoleAbilitiesData $can,
    ) {}
}
