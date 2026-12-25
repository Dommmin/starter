<?php

namespace App\Data\Admin\Themes;

use App\Enums\ThemeFont;
use App\Enums\VisualDirection;
use App\Themes\Stored\StoredTheme;
use App\Themes\Theme;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Closed choices of the theme form. Every one also has "as in the base
 * theme", sent as null.
 */
#[TypeScript]
class ThemeOptionsData extends Data
{
    /**
     * @param  list<ThemeFontOptionData>  $fonts
     * @param  list<string>  $radii
     * @param  list<string>  $effects  `none` removes the effect of the base.
     * @param  list<ThemeLayoutOptionData>  $layouts  Without the standard one, which only replaces another layout of the base.
     */
    public function __construct(
        public array $fonts,
        public array $radii,
        public array $effects,
        public array $layouts,
    ) {}

    public static function available(): self
    {
        return new self(
            fonts: array_map(fn (ThemeFont $font): ThemeFontOptionData => new ThemeFontOptionData($font, $font->family()), ThemeFont::cases()),
            radii: array_keys(StoredTheme::RADII),
            effects: [StoredTheme::NO_EFFECT, ...Theme::EFFECTS],
            layouts: array_map(ThemeLayoutOptionData::fromLayout(...), array_values(array_filter(
                VisualDirection::cases(),
                fn (VisualDirection $layout): bool => $layout !== VisualDirection::Default,
            ))),
        );
    }
}
