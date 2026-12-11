<?php

namespace App\Themes;

/** Winter night: navy and ice, with snow and holiday lights. Decoration: resources/css/themes/holiday.css. */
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
                '--background' => 'oklch(0.974 0.013 235)',
                '--foreground' => 'oklch(0.29 0.06 258)',
                '--card' => 'oklch(0.993 0.006 230)',
                '--card-foreground' => 'oklch(0.29 0.06 258)',
                '--popover' => 'oklch(0.993 0.006 230)',
                '--popover-foreground' => 'oklch(0.29 0.06 258)',
                '--primary' => 'oklch(0.49 0.18 25)',
                '--primary-foreground' => 'oklch(0.985 0.006 230)',
                '--secondary' => 'oklch(0.935 0.03 232)',
                '--secondary-foreground' => 'oklch(0.33 0.075 255)',
                '--muted' => 'oklch(0.952 0.016 235)',
                '--muted-foreground' => 'oklch(0.46 0.035 252)',
                '--accent' => 'oklch(0.925 0.048 222)',
                '--accent-foreground' => 'oklch(0.33 0.075 245)',
                '--destructive' => 'oklch(0.55 0.19 25)',
                '--destructive-foreground' => 'oklch(0.985 0.008 85)',
                '--border' => 'oklch(0.88 0.03 232)',
                '--input' => 'oklch(0.62 0.045 245)',
                '--ring' => 'oklch(0.55 0.12 240)',
                '--chart-1' => 'oklch(0.455 0.165 25)',
                '--chart-2' => 'oklch(0.52 0.11 240)',
                '--chart-3' => 'oklch(0.72 0.12 82)',
                '--chart-4' => 'oklch(0.5 0.12 320)',
                '--chart-5' => 'oklch(0.6 0.07 190)',
                '--sidebar' => 'oklch(0.952 0.016 235)',
                '--sidebar-foreground' => 'oklch(0.29 0.06 258)',
                '--sidebar-primary' => 'oklch(0.49 0.18 25)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.006 230)',
                '--sidebar-accent' => 'oklch(0.925 0.048 222)',
                '--sidebar-accent-foreground' => 'oklch(0.33 0.075 245)',
                '--sidebar-border' => 'oklch(0.88 0.03 232)',
                '--sidebar-ring' => 'oklch(0.55 0.12 240)',
                '--radius' => '0.5rem',
            ],
            'dark' => [
                '--background' => 'oklch(0.19 0.045 260)',
                '--foreground' => 'oklch(0.95 0.015 230)',
                '--card' => 'oklch(0.245 0.055 256)',
                '--card-foreground' => 'oklch(0.95 0.015 230)',
                '--popover' => 'oklch(0.245 0.055 256)',
                '--popover-foreground' => 'oklch(0.95 0.015 230)',
                '--primary' => 'oklch(0.575 0.18 25)',
                '--primary-foreground' => 'oklch(0.985 0.006 230)',
                '--secondary' => 'oklch(0.285 0.055 250)',
                '--secondary-foreground' => 'oklch(0.92 0.025 225)',
                '--muted' => 'oklch(0.255 0.045 256)',
                '--muted-foreground' => 'oklch(0.77 0.035 235)',
                '--accent' => 'oklch(0.33 0.07 235)',
                '--accent-foreground' => 'oklch(0.93 0.045 220)',
                '--destructive' => 'oklch(0.575 0.19 25)',
                '--destructive-foreground' => 'oklch(0.985 0.008 85)',
                '--border' => 'oklch(0.35 0.055 248)',
                '--input' => 'oklch(0.55 0.06 242)',
                '--ring' => 'oklch(0.79 0.095 225)',
                '--brand-text' => 'oklch(0.74 0.14 25)',
                '--chart-1' => 'oklch(0.68 0.16 25)',
                '--chart-2' => 'oklch(0.76 0.095 225)',
                '--chart-3' => 'oklch(0.8 0.11 82)',
                '--chart-4' => 'oklch(0.7 0.11 320)',
                '--chart-5' => 'oklch(0.75 0.08 190)',
                '--sidebar' => 'oklch(0.255 0.045 256)',
                '--sidebar-foreground' => 'oklch(0.95 0.015 230)',
                '--sidebar-primary' => 'oklch(0.575 0.18 25)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.006 230)',
                '--sidebar-accent' => 'oklch(0.33 0.07 235)',
                '--sidebar-accent-foreground' => 'oklch(0.93 0.045 220)',
                '--sidebar-border' => 'oklch(0.35 0.055 248)',
                '--sidebar-ring' => 'oklch(0.79 0.095 225)',
            ],
        ];
    }
}
