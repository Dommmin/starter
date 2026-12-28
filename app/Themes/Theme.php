<?php

namespace App\Themes;

use App\Enums\VisualDirection;

/**
 * A look of the public site: colour and shape tokens for light and dark, a
 * composition and an optional decorative effect.
 *
 * A new theme is one `*Theme` class in this directory, its name and
 * description under `admin.themes.{slug}` and, if it decorates the page,
 * `resources/css/themes/{slug}.css`. Tokens a theme leaves out keep the
 * values of `resources/css/app.css` (the studio look); `dark` must list every
 * token `light` changes. tests/Feature/Themes/ThemeContrastTest measures each theme.
 */
abstract class Theme
{
    public const array EFFECTS = ['snow', 'bubbles', 'aurora'];

    public const array TOKENS = [
        '--background', '--foreground', '--card', '--card-foreground', '--popover', '--popover-foreground',
        '--primary', '--primary-foreground', '--secondary', '--secondary-foreground', '--muted', '--muted-foreground',
        '--accent', '--accent-foreground', '--destructive', '--destructive-foreground', '--border', '--input', '--ring',
        '--chart-1', '--chart-2', '--chart-3', '--chart-4', '--chart-5',
        '--sidebar', '--sidebar-foreground', '--sidebar-primary', '--sidebar-primary-foreground',
        '--sidebar-accent', '--sidebar-accent-foreground', '--sidebar-border', '--sidebar-ring',
        '--surface-subtle', '--surface-raised', '--surface-inverted', '--surface-inverted-foreground',
        '--surface-emphasis', '--surface-emphasis-foreground', '--overlay', '--border-subtle', '--text-subtle',
        '--brand-glow', '--brand-subtle', '--brand-text', '--button-shade',
        '--font-sans', '--font-heading', '--radius', '--control-radius',
    ];

    abstract public function slug(): string;

    /**
     * The theme of the code this one is built on. The document takes its
     * decoration and storefront texts from it.
     */
    public function baseSlug(): string
    {
        return $this->slug();
    }

    /**
     * `data-theme` of the document. The decoration of a theme applies only
     * under its own slug, so any other value leaves it out.
     */
    public function documentSlug(): string
    {
        return $this->baseSlug();
    }

    /**
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    abstract public function tokens(): array;

    /** One of EFFECTS, or null. */
    public function effect(): ?string
    {
        return null;
    }

    /** Composition of the public pages (hero, lists), see VisualDirection. */
    public function layout(): VisualDirection
    {
        return VisualDirection::Default;
    }
}
