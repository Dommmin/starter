<?php

namespace App\Themes;

/** Winter holidays with snow and lights. Decoration: resources/css/themes/holiday.css. */
final class HolidayTheme extends Theme
{
    public function slug(): string
    {
        return 'holiday';
    }

    public function effect(): string
    {
        return 'snow';
    }

    public function tokens(): array
    {
        return [
            'light' => [
                '--background' => 'oklch(0.976 0.014 85)',
                '--foreground' => 'oklch(0.286 0.032 155)',
                '--card' => 'oklch(0.993 0.008 85)',
                '--card-foreground' => 'oklch(0.286 0.032 155)',
                '--popover' => 'oklch(0.993 0.008 85)',
                '--popover-foreground' => 'oklch(0.286 0.032 155)',
                '--primary' => 'oklch(0.455 0.165 25)',
                '--primary-foreground' => 'oklch(0.985 0.008 85)',
                '--secondary' => 'oklch(0.94 0.022 150)',
                '--secondary-foreground' => 'oklch(0.33 0.055 155)',
                '--muted' => 'oklch(0.955 0.014 85)',
                '--muted-foreground' => 'oklch(0.46 0.018 150)',
                '--accent' => 'oklch(0.94 0.045 88)',
                '--accent-foreground' => 'oklch(0.34 0.05 70)',
                '--destructive' => 'oklch(0.55 0.19 25)',
                '--destructive-foreground' => 'oklch(0.985 0.008 85)',
                '--border' => 'oklch(0.885 0.022 85)',
                '--input' => 'oklch(0.645 0.022 85)',
                '--ring' => 'oklch(0.62 0.12 80)',
                '--chart-1' => 'oklch(0.455 0.165 25)',
                '--chart-2' => 'oklch(0.5 0.09 155)',
                '--chart-3' => 'oklch(0.72 0.12 82)',
                '--chart-4' => 'oklch(0.5 0.12 320)',
                '--chart-5' => 'oklch(0.6 0.08 220)',
                '--sidebar' => 'oklch(0.958 0.016 85)',
                '--sidebar-foreground' => 'oklch(0.286 0.032 155)',
                '--sidebar-primary' => 'oklch(0.455 0.165 25)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.008 85)',
                '--sidebar-accent' => 'oklch(0.94 0.045 88)',
                '--sidebar-accent-foreground' => 'oklch(0.34 0.05 70)',
                '--sidebar-border' => 'oklch(0.885 0.022 85)',
                '--sidebar-ring' => 'oklch(0.62 0.12 80)',
                '--radius' => '0.5rem',
            ],
            'dark' => [
                '--background' => 'oklch(0.196 0.024 158)',
                '--foreground' => 'oklch(0.93 0.014 85)',
                '--card' => 'oklch(0.236 0.026 158)',
                '--card-foreground' => 'oklch(0.93 0.014 85)',
                '--popover' => 'oklch(0.236 0.026 158)',
                '--popover-foreground' => 'oklch(0.93 0.014 85)',
                '--primary' => 'oklch(0.575 0.17 25)',
                '--primary-foreground' => 'oklch(0.985 0.008 85)',
                '--secondary' => 'oklch(0.27 0.028 158)',
                '--secondary-foreground' => 'oklch(0.9 0.02 85)',
                '--muted' => 'oklch(0.255 0.022 158)',
                '--muted-foreground' => 'oklch(0.75 0.018 85)',
                '--accent' => 'oklch(0.34 0.055 88)',
                '--accent-foreground' => 'oklch(0.92 0.06 88)',
                '--destructive' => 'oklch(0.575 0.19 25)',
                '--destructive-foreground' => 'oklch(0.985 0.008 85)',
                '--border' => 'oklch(0.33 0.028 158)',
                '--input' => 'oklch(0.5 0.028 158)',
                '--ring' => 'oklch(0.7 0.1 82)',
                '--brand-text' => 'oklch(0.74 0.14 25)',
                '--chart-1' => 'oklch(0.68 0.16 25)',
                '--chart-2' => 'oklch(0.7 0.09 155)',
                '--chart-3' => 'oklch(0.8 0.11 82)',
                '--chart-4' => 'oklch(0.7 0.11 320)',
                '--chart-5' => 'oklch(0.75 0.08 220)',
                '--sidebar' => 'oklch(0.215 0.025 158)',
                '--sidebar-foreground' => 'oklch(0.93 0.014 85)',
                '--sidebar-primary' => 'oklch(0.575 0.17 25)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.008 85)',
                '--sidebar-accent' => 'oklch(0.34 0.055 88)',
                '--sidebar-accent-foreground' => 'oklch(0.92 0.06 88)',
                '--sidebar-border' => 'oklch(0.33 0.028 158)',
                '--sidebar-ring' => 'oklch(0.7 0.1 82)',
            ],
        ];
    }
}
