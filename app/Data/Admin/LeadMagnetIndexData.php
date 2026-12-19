<?php

namespace App\Data\Admin;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/lead-magnets/index` screen.
 */
#[TypeScript]
class LeadMagnetIndexData extends Data
{
    /**
     * @param  list<LeadMagnetListItemData>  $items
     */
    public function __construct(
        public array $items,
        public bool $canCreate,
    ) {}
}
