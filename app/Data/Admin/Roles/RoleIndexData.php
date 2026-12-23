<?php

namespace App\Data\Admin\Roles;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/roles/index` screen.
 */
#[TypeScript]
class RoleIndexData extends Data
{
    /**
     * @param  list<RoleRowData>  $items
     */
    public function __construct(
        public array $items,
        public RoleIndexAbilitiesData $can,
    ) {}
}
