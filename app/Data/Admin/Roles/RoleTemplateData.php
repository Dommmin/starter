<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A role whose permissions the actor may copy into the form.
 */
#[TypeScript]
class RoleTemplateData extends Data
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $value,
        public string $label,
        public array $permissions,
    ) {}
}
