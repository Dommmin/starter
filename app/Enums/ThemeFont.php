<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Typefaces a custom theme may use: the public ones hosted by
 * `vite.config.ts`, with the fallbacks of app.css and the compositions.
 */
#[TypeScript]
enum ThemeFont: string
{
    case Inter = 'inter';
    case SpaceGrotesk = 'space-grotesk';
    case Fraunces = 'fraunces';
    case BarlowCondensed = 'barlow-condensed';
    case IbmPlexSans = 'ibm-plex-sans';
    case Manrope = 'manrope';

    /** Name of the family, as hosted and as shown in the panel. */
    public function family(): string
    {
        return match ($this) {
            self::Inter => 'Inter',
            self::SpaceGrotesk => 'Space Grotesk',
            self::Fraunces => 'Fraunces',
            self::BarlowCondensed => 'Barlow Condensed',
            self::IbmPlexSans => 'IBM Plex Sans',
            self::Manrope => 'Manrope',
        };
    }

    /** Value of `--font-sans` or `--font-heading`; it refers to neither, so it fits both. */
    public function stack(): string
    {
        return "'{$this->family()}', ".match ($this) {
            self::Inter => "ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji', 'Segoe UI Symbol', 'Noto Color Emoji'",
            self::Fraunces => 'ui-serif, Georgia, Cambria, serif',
            default => 'ui-sans-serif, system-ui, sans-serif',
        };
    }
}
