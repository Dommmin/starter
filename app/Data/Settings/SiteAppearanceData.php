<?php

namespace App\Data\Settings;

use App\Enums\ThemePreference;
use App\Enums\VisualDirection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden;

/**
 * Document-level appearance rendered by the Blade root view: the theme
 * (`data-theme`, its tokens and decoration stylesheet), its composition
 * (`data-direction`), light or dark before the visitor picks, the favicon
 * from the media library, the app icon used as the touch icon and the Search Console verification token.
 */
#[Hidden]
class SiteAppearanceData extends Data
{
    /**
     * @param  array{light: string, dark: string}  $backgrounds
     */
    public function __construct(
        public string $theme,
        public ?string $themeEffect,
        public string $themeCss,
        public ?string $themeStylesheet,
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
