<?php

namespace App\Themes;

/**
 * Frosted glass over soft coloured light: deep navy with blue, violet and mint
 * glows. Token values stay opaque so contrast is measurable; the translucency
 * is added in resources/css/themes/glass.css.
 */
final class GlassTheme extends Theme
{
    public function slug(): string
    {
        return 'glass';
    }

    public function tokens(): array
    {
        return [
            'light' => [
                '--background' => 'oklch(0.965 0.016 262)',
                '--foreground' => 'oklch(0.27 0.045 268)',
                '--card' => 'oklch(0.995 0.005 262)',
                '--card-foreground' => 'oklch(0.27 0.045 268)',
                '--popover' => 'oklch(0.995 0.005 262)',
                '--popover-foreground' => 'oklch(0.27 0.045 268)',
                '--primary' => 'oklch(0.5 0.18 268)',
                '--primary-foreground' => 'oklch(0.99 0.006 262)',
                '--secondary' => 'oklch(0.94 0.026 262)',
                '--secondary-foreground' => 'oklch(0.33 0.07 268)',
                '--muted' => 'oklch(0.95 0.02 262)',
                '--muted-foreground' => 'oklch(0.48 0.04 266)',
                '--accent' => 'oklch(0.93 0.045 190)',
                '--accent-foreground' => 'oklch(0.32 0.08 200)',
                '--destructive' => 'oklch(0.56 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.89 0.025 262)',
                '--input' => 'oklch(0.62 0.04 264)',
                '--ring' => 'oklch(0.5 0.18 268)',
                '--chart-1' => 'oklch(0.5 0.18 268)',
                '--chart-2' => 'oklch(0.58 0.12 190)',
                '--chart-3' => 'oklch(0.55 0.17 305)',
                '--chart-4' => 'oklch(0.68 0.14 55)',
                '--chart-5' => 'oklch(0.62 0.13 145)',
                '--sidebar' => 'oklch(0.955 0.018 262)',
                '--sidebar-foreground' => 'oklch(0.27 0.045 268)',
                '--sidebar-primary' => 'oklch(0.5 0.18 268)',
                '--sidebar-primary-foreground' => 'oklch(0.99 0.006 262)',
                '--sidebar-accent' => 'oklch(0.93 0.045 190)',
                '--sidebar-accent-foreground' => 'oklch(0.32 0.08 200)',
                '--sidebar-border' => 'oklch(0.89 0.025 262)',
                '--sidebar-ring' => 'oklch(0.5 0.18 268)',
                '--radius' => '1.1rem',
            ],
            'dark' => [
                '--background' => 'oklch(0.17 0.035 268)',
                '--foreground' => 'oklch(0.95 0.014 262)',
                '--card' => 'oklch(0.245 0.045 268)',
                '--card-foreground' => 'oklch(0.95 0.014 262)',
                '--popover' => 'oklch(0.26 0.045 268)',
                '--popover-foreground' => 'oklch(0.95 0.014 262)',
                '--primary' => 'oklch(0.74 0.13 268)',
                '--primary-foreground' => 'oklch(0.17 0.04 268)',
                '--secondary' => 'oklch(0.29 0.045 268)',
                '--secondary-foreground' => 'oklch(0.92 0.02 262)',
                '--muted' => 'oklch(0.26 0.04 268)',
                '--muted-foreground' => 'oklch(0.74 0.035 264)',
                '--accent' => 'oklch(0.34 0.06 195)',
                '--accent-foreground' => 'oklch(0.92 0.05 190)',
                '--destructive' => 'oklch(0.58 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.36 0.045 268)',
                '--input' => 'oklch(0.52 0.045 266)',
                '--ring' => 'oklch(0.74 0.13 268)',
                '--chart-1' => 'oklch(0.74 0.13 268)',
                '--chart-2' => 'oklch(0.76 0.12 190)',
                '--chart-3' => 'oklch(0.7 0.15 305)',
                '--chart-4' => 'oklch(0.78 0.13 60)',
                '--chart-5' => 'oklch(0.76 0.13 150)',
                '--sidebar' => 'oklch(0.2 0.035 268)',
                '--sidebar-foreground' => 'oklch(0.95 0.014 262)',
                '--sidebar-primary' => 'oklch(0.74 0.13 268)',
                '--sidebar-primary-foreground' => 'oklch(0.17 0.04 268)',
                '--sidebar-accent' => 'oklch(0.34 0.06 195)',
                '--sidebar-accent-foreground' => 'oklch(0.92 0.05 190)',
                '--sidebar-border' => 'oklch(0.36 0.045 268)',
                '--sidebar-ring' => 'oklch(0.74 0.13 268)',
                '--radius' => '1.1rem',
            ],
        ];
    }
}
