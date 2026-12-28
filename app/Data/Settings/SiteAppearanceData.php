<?php

namespace App\Data\Settings;

use App\Enums\ThemePreference;
use App\Enums\VisualDirection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden;

/**
 * Document-level appearance rendered by the Blade root view: the theme (its
 * tokens and stylesheets), its composition
 * (`data-direction`), light or dark before the visitor picks, the favicon
 * from the media library, the app icon used as the touch icon and the Search Console verification token.
 */
#[Hidden]
class SiteAppearanceData extends Data
{
    /**
     * @param  string  $theme  Slug of the chosen theme.
     * @param  string  $baseTheme  Theme of the code whose decoration and storefront texts apply.
     * @param  string  $documentTheme  `data-theme`: the base theme, or `theme` when a chosen layout replaces its decoration.
     * @param  string  $themeVersion  Changes with anything visitors see of the theme.
     * @param  string|null  $themeCustomCss  Checked by StoredTheme; the root view prints it unescaped.
     * @param  list<string>  $themeStylesheets
     * @param  array{light: string, dark: string}  $backgrounds
     */
    public function __construct(
        public string $theme,
        public string $baseTheme,
        public string $documentTheme,
        public string $themeVersion,
        public ?string $themeEffect,
        public string $themeCss,
        public ?string $themeCustomCss,
        public array $themeStylesheets,
        public array $backgrounds,
        public bool $isThemePreview,
        public VisualDirection $direction,
        public ThemePreference $defaultTheme,
        public ?string $faviconUrl,
        public ?string $faviconType,
        public ?string $appleTouchIconUrl,
        public ?string $googleSiteVerification,
    ) {}
}
