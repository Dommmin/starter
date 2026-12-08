<?php

namespace App\Themes;

/** Violet hour with aurora veils. Decoration: resources/css/themes/purple.css. */
final class PurpleTheme extends Theme
{
    public function slug(): string
    {
        return 'purple';
    }

    public function effect(): string
    {
        return 'aurora';
    }

    public function tokens(): array
    {
        return [
            'light' => [
                '--background' => 'oklch(0.985 0.008 300)',
                '--foreground' => 'oklch(0.27 0.04 305)',
                '--card' => 'oklch(0.998 0.004 300)',
                '--card-foreground' => 'oklch(0.27 0.04 305)',
                '--popover' => 'oklch(0.998 0.004 300)',
                '--popover-foreground' => 'oklch(0.27 0.04 305)',
                '--primary' => 'oklch(0.47 0.19 300)',
                '--primary-foreground' => 'oklch(0.99 0.005 300)',
                '--secondary' => 'oklch(0.955 0.016 300)',
                '--secondary-foreground' => 'oklch(0.33 0.06 305)',
                '--muted' => 'oklch(0.962 0.012 300)',
                '--muted-foreground' => 'oklch(0.5 0.035 300)',
                '--accent' => 'oklch(0.94 0.032 315)',
                '--accent-foreground' => 'oklch(0.34 0.11 305)',
                '--destructive' => 'oklch(0.58 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.9 0.02 300)',
                '--input' => 'oklch(0.655 0.02 300)',
                '--ring' => 'oklch(0.47 0.19 300)',
                '--chart-1' => 'oklch(0.47 0.19 300)',
                '--chart-2' => 'oklch(0.55 0.18 340)',
                '--chart-3' => 'oklch(0.45 0.15 275)',
                '--chart-4' => 'oklch(0.62 0.16 10)',
                '--chart-5' => 'oklch(0.72 0.12 80)',
                '--sidebar' => 'oklch(0.972 0.012 300)',
                '--sidebar-foreground' => 'oklch(0.27 0.04 305)',
                '--sidebar-primary' => 'oklch(0.47 0.19 300)',
                '--sidebar-primary-foreground' => 'oklch(0.99 0.005 300)',
                '--sidebar-accent' => 'oklch(0.94 0.032 315)',
                '--sidebar-accent-foreground' => 'oklch(0.34 0.11 305)',
                '--sidebar-border' => 'oklch(0.9 0.02 300)',
                '--sidebar-ring' => 'oklch(0.47 0.19 300)',
                '--radius' => '0.75rem',
            ],
            'dark' => [
                '--background' => 'oklch(0.17 0.028 305)',
                '--foreground' => 'oklch(0.93 0.02 300)',
                '--card' => 'oklch(0.22 0.032 305)',
                '--card-foreground' => 'oklch(0.93 0.02 300)',
                '--popover' => 'oklch(0.22 0.032 305)',
                '--popover-foreground' => 'oklch(0.93 0.02 300)',
                '--primary' => 'oklch(0.72 0.17 300)',
                '--primary-foreground' => 'oklch(0.17 0.03 305)',
                '--secondary' => 'oklch(0.26 0.03 305)',
                '--secondary-foreground' => 'oklch(0.9 0.02 300)',
                '--muted' => 'oklch(0.21 0.028 305)',
                '--muted-foreground' => 'oklch(0.72 0.03 300)',
                '--accent' => 'oklch(0.31 0.06 310)',
                '--accent-foreground' => 'oklch(0.9 0.05 310)',
                '--destructive' => 'oklch(0.58 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.32 0.035 305)',
                '--input' => 'oklch(0.495 0.035 305)',
                '--ring' => 'oklch(0.72 0.17 300)',
                '--chart-1' => 'oklch(0.72 0.17 300)',
                '--chart-2' => 'oklch(0.7 0.16 340)',
                '--chart-3' => 'oklch(0.66 0.14 275)',
                '--chart-4' => 'oklch(0.75 0.15 10)',
                '--chart-5' => 'oklch(0.8 0.11 80)',
                '--sidebar' => 'oklch(0.19 0.026 305)',
                '--sidebar-foreground' => 'oklch(0.93 0.02 300)',
                '--sidebar-primary' => 'oklch(0.72 0.17 300)',
                '--sidebar-primary-foreground' => 'oklch(0.17 0.03 305)',
                '--sidebar-accent' => 'oklch(0.31 0.06 310)',
                '--sidebar-accent-foreground' => 'oklch(0.9 0.05 310)',
                '--sidebar-border' => 'oklch(0.32 0.035 305)',
                '--sidebar-ring' => 'oklch(0.72 0.17 300)',
                '--radius' => '0.75rem',
            ],
        ];
    }
}
