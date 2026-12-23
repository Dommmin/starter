<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * UI hints of the role list.
 */
#[TypeScript]
class RoleIndexAbilitiesData extends Data
{
    public function __construct(
        public bool $create,
    ) {}
}
