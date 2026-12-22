<?php

namespace App\Data\Admin\Menu;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One entry of the panel menu.
 */
#[TypeScript]
class AdminMenuItemData extends Data
{
    /**
     * @param  string  $icon  Kebab-case lucide icon name.
     * @param  list<string>  $keywords  Extra words the search matches.
     * @param  bool  $searchOnly  Listed by the search, not drawn in the sidebar.
     * @param  list<AdminMenuItemData>  $children
     */
    public function __construct(
        public string $id,
        public string $label,
        public string $href,
        public string $icon,
        public array $keywords,
        public bool $searchOnly,
        public array $children,
    ) {}
}
