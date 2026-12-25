<?php

namespace App\Data\Admin\Themes;

use App\Enums\VisualDirection;
use App\Themes\Theme;
use App\Themes\ThemeContrast;
use App\Themes\ThemeStylesheet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The theme of the code behind the edited one. `colors` (light mode),
 * `effect` and `layout` apply where the setting is null.
 */
#[TypeScript]
class ThemeBaseData extends Data
{
    public function __construct(
        public string $slug,
        public string $name,
        public ThemeColorsData $colors,
        public ?string $effect,
        public VisualDirection $layout,
    ) {}

    public static function fromTheme(Theme $theme, string $name, ThemeStylesheet $stylesheet, ThemeContrast $contrast): self
    {
        $variables = $stylesheet->resolved($theme, 'light');
        $hex = fn (string $token): string => $contrast->color($token, $variables)->hex();

        return new self(
            slug: $theme->slug(),
            name: $name,
            colors: new ThemeColorsData($hex('--primary'), $hex('--background'), $hex('--foreground')),
            effect: $theme->effect(),
            layout: $theme->layout(),
        );
    }
}
