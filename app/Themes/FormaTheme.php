<?php

namespace App\Themes;

use App\Enums\VisualDirection;

/** Deep lacquer green on cool plaster, light geometric headings. Fonts and decoration: resources/css/themes/forma.css. */
final class FormaTheme extends Theme
{
    public function slug(): string
    {
        return 'forma';
    }

    public function layout(): VisualDirection
    {
        return VisualDirection::Editorial;
    }

    public function tokens(): array
    {
        $fonts = [
            '--font-sans' => "'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif",
            '--font-heading' => "'Jost', 'Century Gothic', ui-sans-serif, system-ui, sans-serif",
        ];

        return [
            'light' => [
                '--background' => 'oklch(0.968 0.004 150)',
                '--foreground' => 'oklch(0.23 0.012 165)',
                '--card' => 'oklch(0.99 0.002 150)',
                '--card-foreground' => 'oklch(0.23 0.012 165)',
                '--popover' => 'oklch(0.99 0.002 150)',
                '--popover-foreground' => 'oklch(0.23 0.012 165)',
                '--primary' => 'oklch(0.37 0.055 163)',
                '--primary-foreground' => 'oklch(0.985 0.004 150)',
                '--secondary' => 'oklch(0.925 0.008 150)',
                '--secondary-foreground' => 'oklch(0.28 0.014 165)',
                '--muted' => 'oklch(0.94 0.006 150)',
                '--muted-foreground' => 'oklch(0.46 0.014 165)',
                '--accent' => 'oklch(0.9 0.022 155)',
                '--accent-foreground' => 'oklch(0.3 0.045 163)',
                '--destructive' => 'oklch(0.52 0.19 27)',
                '--destructive-foreground' => 'oklch(0.99 0.003 25)',
                '--border' => 'oklch(0.87 0.008 150)',
                '--input' => 'oklch(0.61 0.012 165)',
                '--ring' => 'oklch(0.37 0.055 163)',
                '--chart-1' => 'oklch(0.37 0.055 163)',
                '--chart-2' => 'oklch(0.55 0.07 150)',
                '--chart-3' => 'oklch(0.46 0.04 200)',
                '--chart-4' => 'oklch(0.66 0.09 85)',
                '--chart-5' => 'oklch(0.58 0.11 45)',
                '--sidebar' => 'oklch(0.955 0.005 150)',
                '--sidebar-foreground' => 'oklch(0.23 0.012 165)',
                '--sidebar-primary' => 'oklch(0.37 0.055 163)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.004 150)',
                '--sidebar-accent' => 'oklch(0.9 0.022 155)',
                '--sidebar-accent-foreground' => 'oklch(0.3 0.045 163)',
                '--sidebar-border' => 'oklch(0.87 0.008 150)',
                '--sidebar-ring' => 'oklch(0.37 0.055 163)',
                '--surface-emphasis' => 'oklch(0.27 0.03 165)',
                '--surface-emphasis-foreground' => 'oklch(0.968 0.004 150)',
                ...$fonts,
            ],
            'dark' => [
                '--background' => 'oklch(0.19 0.009 165)',
                '--foreground' => 'oklch(0.93 0.006 150)',
                '--card' => 'oklch(0.23 0.011 165)',
                '--card-foreground' => 'oklch(0.93 0.006 150)',
                '--popover' => 'oklch(0.23 0.011 165)',
                '--popover-foreground' => 'oklch(0.93 0.006 150)',
                '--primary' => 'oklch(0.82 0.055 155)',
                '--primary-foreground' => 'oklch(0.2 0.02 165)',
                '--secondary' => 'oklch(0.27 0.012 165)',
                '--secondary-foreground' => 'oklch(0.9 0.008 150)',
                '--muted' => 'oklch(0.235 0.01 165)',
                '--muted-foreground' => 'oklch(0.73 0.012 160)',
                '--accent' => 'oklch(0.33 0.03 163)',
                '--accent-foreground' => 'oklch(0.92 0.03 155)',
                '--destructive' => 'oklch(0.52 0.2 27)',
                '--destructive-foreground' => 'oklch(0.99 0.003 25)',
                '--border' => 'oklch(0.33 0.014 165)',
                '--input' => 'oklch(0.55 0.014 165)',
                '--ring' => 'oklch(0.82 0.055 155)',
                '--chart-1' => 'oklch(0.82 0.055 155)',
                '--chart-2' => 'oklch(0.7 0.08 150)',
                '--chart-3' => 'oklch(0.66 0.05 200)',
                '--chart-4' => 'oklch(0.8 0.09 85)',
                '--chart-5' => 'oklch(0.72 0.11 45)',
                '--sidebar' => 'oklch(0.21 0.01 165)',
                '--sidebar-foreground' => 'oklch(0.93 0.006 150)',
                '--sidebar-primary' => 'oklch(0.82 0.055 155)',
                '--sidebar-primary-foreground' => 'oklch(0.2 0.02 165)',
                '--sidebar-accent' => 'oklch(0.33 0.03 163)',
                '--sidebar-accent-foreground' => 'oklch(0.92 0.03 155)',
                '--sidebar-border' => 'oklch(0.33 0.014 165)',
                '--sidebar-ring' => 'oklch(0.82 0.055 155)',
                '--surface-emphasis' => 'oklch(0.28 0.028 165)',
                '--surface-emphasis-foreground' => 'oklch(0.93 0.006 150)',
                ...$fonts,
            ],
        ];
    }
}
