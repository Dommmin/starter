<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * UI hints only; every operation is authorized again on the backend. On the
 * create screen `update` says the form can be saved.
 */
#[TypeScript]
class RoleAbilitiesData extends Data
{
    public function __construct(
        public bool $update,
        public bool $delete,
    ) {}
}
