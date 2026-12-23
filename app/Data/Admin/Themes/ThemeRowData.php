<?php

namespace App\Data\Admin\Themes;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One theme of the list.
 */
#[TypeScript]
class ThemeRowData extends Data
{
    /**
     * @param  int|null  $id  Null for a theme of the code, which can only be copied.
     * @param  string|null  $baseName  Null for a theme of the code and when the base is gone.
     * @param  string|null  $effect  Decorative effect, for the sample.
     * @param  bool  $isActive  Chosen in the site settings. A broken theme may be active: visitors then see the default one, which is marked too.
     * @param  bool  $isWorking  False when the theme can no longer be shown.
     * @param  bool  $hasReservedSettings  The theme has settings only `themes.advanced` may change, and the reader does not hold it.
     */
    public function __construct(
        public ?int $id,
        public string $slug,
        public string $name,
        public ?string $baseName,
        public ?string $effect,
        public bool $isActive,
        public bool $isWorking,
        public bool $hasReservedSettings,
        public ThemeAbilitiesData $can,
    ) {}
}
