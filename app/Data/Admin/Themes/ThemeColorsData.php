<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The three colours of the form as `#rrggbb`.
 */
#[TypeScript]
class ThemeColorsData extends Data
{
    public function __construct(
        public string $primary,
        public string $background,
        public string $text,
    ) {}
}
