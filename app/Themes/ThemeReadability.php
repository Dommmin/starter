<?php

namespace App\Themes;

use App\Data\Admin\Themes\ContrastFailureData;

/**
 * Colour pairs of a theme that are too close to read, in both modes.
 */
class ThemeReadability
{
    public function __construct(
        private readonly ThemeStylesheet $stylesheet,
        private readonly ThemeContrast $contrast,
    ) {}

    /**
     * @return list<ContrastFailureData>
     */
    public function failures(Theme $theme): array
    {
        $failures = [];

        foreach (['light', 'dark'] as $mode) {
            foreach ($this->contrast->failures($this->stylesheet->resolved($theme, $mode)) as $failure) {
                $failures[] = new ContrastFailureData(
                    mode: $mode,
                    front: $failure['front'],
                    back: $failure['back'],
                    // Rounded down, so a failed pair never reads as the minimum.
                    ratio: floor($failure['ratio'] * 100) / 100,
                    minimum: $failure['minimum'],
                );
            }
        }

        return $failures;
    }
}
