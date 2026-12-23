<?php

namespace App\Data\Admin\Themes;

use App\Enums\ThemeFont;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A typeface to choose; `label` is the name of the family.
 */
#[TypeScript]
class ThemeFontOptionData extends Data
{
    public function __construct(
        public ThemeFont $value,
        public string $label,
    ) {}
}
