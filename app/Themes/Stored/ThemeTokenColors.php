<?php

namespace App\Themes\Stored;

use App\Models\CustomTheme;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeContrast;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeStylesheet;
use InvalidArgumentException;

/**
 * The colour each token has without an override of its own, for the advanced
 * form: `#rrggbb`, or the CSS value of the overlay, which may be translucent.
 * Colours that follow an overridden one follow it here too.
 */
class ThemeTokenColors
{
    private const array NAMED = ['black' => '#000000', 'white' => '#ffffff'];

    public function __construct(
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeRegistry $registry,
        private readonly ThemeStylesheet $stylesheet,
        private readonly ThemeContrast $contrast,
    ) {}

    /**
     * @return array{light: array<string, string>, dark: array<string, string>}|null Null when the base theme is gone.
     */
    public function of(CustomTheme $record): ?array
    {
        $base = $this->registry->find($record->base_theme);

        if ($base === null) {
            return null;
        }

        $plain = (clone $record)->forceFill(['overrides' => null, 'custom_css' => null]);
        $calculated = $this->theme($plain) ?? $base;
        $theme = $this->theme($record) ?? $calculated;

        return [
            'light' => $this->colors($record, $theme, $calculated, 'light'),
            'dark' => $this->colors($record, $theme, $calculated, 'dark'),
        ];
    }

    private function theme(CustomTheme $record): ?StoredTheme
    {
        try {
            return $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    private function colors(CustomTheme $record, Theme $theme, Theme $calculated, string $mode): array
    {
        $chosen = $this->stylesheet->resolved($theme, $mode) + StoredTheme::DECORATION_DEFAULTS[$mode];
        $plain = $this->stylesheet->resolved($calculated, $mode) + StoredTheme::DECORATION_DEFAULTS[$mode];
        $colors = [];

        foreach (StoredTheme::colorTokens() as $token) {
            $variables = isset($record->overrides[$mode][$token]) ? $plain : $chosen;
            $value = $variables[$token];
            $colors[$token] = $token === '--overlay'
                ? $value
                : self::NAMED[$value] ?? $this->contrast->color($token, $variables)->hex();
        }

        return $colors;
    }
}
