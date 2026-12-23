<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/themes/index` screen.
 */
#[TypeScript]
class ThemeIndexData extends Data
{
    /**
     * @param  list<ThemeRowData>  $items  Themes of the code first, then the stored ones by name.
     */
    public function __construct(
        public array $items,
        public ThemeIndexAbilitiesData $can,
    ) {}
}
