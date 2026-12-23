<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The theme a new one copies. `slug` is sent back as `source`; `settings` are
 * the starting values of the form. The other two as in ThemeFormData: a copy
 * keeps the advanced settings of its source.
 */
#[TypeScript]
class ThemeSourceData extends Data
{
    public function __construct(
        public string $slug,
        public string $name,
        public ThemeSettingsData $settings,
        public bool $hasReservedSettings,
        public ?ThemeAdvancedData $advanced,
    ) {}
}
