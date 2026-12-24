<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * UI hints of the theme list.
 */
#[TypeScript]
class ThemeIndexAbilitiesData extends Data
{
    public function __construct(
        public bool $create,
        public bool $suggest,
    ) {}
}
