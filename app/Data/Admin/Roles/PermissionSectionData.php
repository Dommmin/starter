<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One section of the role editor and the permissions of each of its levels.
 * Every level contains the previous one, so two levels may be equal and the
 * lower ones may be empty.
 */
#[TypeScript]
class PermissionSectionData extends Data
{
    /**
     * @param  list<string>  $view
     * @param  list<string>  $edit
     * @param  list<string>  $full
     */
    public function __construct(
        public string $id,
        public string $label,
        public array $view,
        public array $edit,
        public array $full,
    ) {}
}
