<?php

namespace App\Themes;

/** Deep-sea palette with rising bubbles. Decoration: resources/css/themes/ocean.css. */
final class OceanTheme extends Theme
{
    public function slug(): string
    {
        return 'ocean';
    }

    public function effect(): string
    {
        return 'bubbles';
    }

    public function tokens(): array
    {
        return [
            'light' => [
                '--background' => 'oklch(0.985 0.008 205)',
                '--foreground' => 'oklch(0.27 0.035 218)',
                '--card' => 'oklch(0.997 0.005 205)',
                '--card-foreground' => 'oklch(0.27 0.035 218)',
                '--popover' => 'oklch(0.997 0.005 205)',
                '--popover-foreground' => 'oklch(0.27 0.035 218)',
                '--primary' => 'oklch(0.46 0.115 212)',
                '--primary-foreground' => 'oklch(0.99 0.01 205)',
                '--secondary' => 'oklch(0.955 0.018 205)',
                '--secondary-foreground' => 'oklch(0.32 0.055 215)',
                '--muted' => 'oklch(0.962 0.014 205)',
                '--muted-foreground' => 'oklch(0.5 0.035 215)',
                '--accent' => 'oklch(0.93 0.04 195)',
                '--accent-foreground' => 'oklch(0.32 0.08 210)',
                '--destructive' => 'oklch(0.58 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.9 0.022 205)',
                '--input' => 'oklch(0.65 0.022 205)',
                '--ring' => 'oklch(0.46 0.115 212)',
                '--chart-1' => 'oklch(0.46 0.115 212)',
                '--chart-2' => 'oklch(0.55 0.1 190)',
                '--chart-3' => 'oklch(0.42 0.09 230)',
                '--chart-4' => 'oklch(0.68 0.14 45)',
                '--chart-5' => 'oklch(0.7 0.12 80)',
                '--sidebar' => 'oklch(0.972 0.012 205)',
                '--sidebar-foreground' => 'oklch(0.27 0.035 218)',
                '--sidebar-primary' => 'oklch(0.46 0.115 212)',
                '--sidebar-primary-foreground' => 'oklch(0.99 0.01 205)',
                '--sidebar-accent' => 'oklch(0.93 0.04 195)',
                '--sidebar-accent-foreground' => 'oklch(0.32 0.08 210)',
                '--sidebar-border' => 'oklch(0.9 0.022 205)',
                '--sidebar-ring' => 'oklch(0.46 0.115 212)',
                '--radius' => '0.85rem',
            ],
            'dark' => [
                '--background' => 'oklch(0.19 0.03 218)',
                '--foreground' => 'oklch(0.93 0.02 200)',
                '--card' => 'oklch(0.235 0.035 216)',
                '--card-foreground' => 'oklch(0.93 0.02 200)',
                '--popover' => 'oklch(0.235 0.035 216)',
                '--popover-foreground' => 'oklch(0.93 0.02 200)',
                '--primary' => 'oklch(0.74 0.12 192)',
                '--primary-foreground' => 'oklch(0.18 0.035 218)',
                '--secondary' => 'oklch(0.27 0.03 215)',
                '--secondary-foreground' => 'oklch(0.9 0.02 200)',
                '--muted' => 'oklch(0.245 0.03 215)',
                '--muted-foreground' => 'oklch(0.72 0.03 205)',
                '--accent' => 'oklch(0.32 0.055 200)',
                '--accent-foreground' => 'oklch(0.9 0.05 190)',
                '--destructive' => 'oklch(0.58 0.19 25)',
                '--destructive-foreground' => 'oklch(0.99 0.005 25)',
                '--border' => 'oklch(0.33 0.035 215)',
                '--input' => 'oklch(0.5 0.035 215)',
                '--ring' => 'oklch(0.74 0.12 192)',
                '--chart-1' => 'oklch(0.74 0.12 192)',
                '--chart-2' => 'oklch(0.68 0.11 205)',
                '--chart-3' => 'oklch(0.58 0.1 225)',
                '--chart-4' => 'oklch(0.76 0.13 45)',
                '--chart-5' => 'oklch(0.8 0.1 85)',
                '--sidebar' => 'oklch(0.21 0.028 218)',
                '--sidebar-foreground' => 'oklch(0.93 0.02 200)',
                '--sidebar-primary' => 'oklch(0.74 0.12 192)',
                '--sidebar-primary-foreground' => 'oklch(0.18 0.035 218)',
                '--sidebar-accent' => 'oklch(0.32 0.055 200)',
                '--sidebar-accent-foreground' => 'oklch(0.9 0.05 190)',
                '--sidebar-border' => 'oklch(0.33 0.035 215)',
                '--sidebar-ring' => 'oklch(0.74 0.12 192)',
                '--radius' => '0.85rem',
            ],
        ];
    }
}
