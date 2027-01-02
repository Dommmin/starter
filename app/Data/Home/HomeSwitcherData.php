<?php

namespace App\Data\Home;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Rendered `switcher` section; never built without at least one view.
 */
#[TypeScript]
class HomeSwitcherData extends Data
{
    /**
     * @param  list<HomeSwitcherItemData>  $items
     */
    public function __construct(
        public array $items,
        public ?string $title = null,
        public ?string $description = null,
    ) {}
}
