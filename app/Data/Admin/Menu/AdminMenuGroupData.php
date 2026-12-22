<?php

namespace App\Data\Admin\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A heading of the panel menu with the entries the user may open.
 */
#[TypeScript]
class AdminMenuGroupData extends Data
{
    /**
     * @param  list<AdminMenuItemData>  $items
     */
    public function __construct(
        public string $id,
        public ?string $label,
        public bool $defaultOpen,
        public array $items,
    ) {}
}
