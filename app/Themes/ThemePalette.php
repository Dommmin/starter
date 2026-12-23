<?php

namespace App\Themes;

/**
 * Colour tokens of a theme from three colours. The chosen ones stay as they
 * are in the light mode; text too close to the background is left for
 * ThemeContrast to report.
 *
 * Not set here: `--chart-*`, `--destructive*`, `--sidebar*` and `--overlay`
 * (translucent), nor fonts and radii. The other surface, border and brand
 * tokens follow the ones set here through ThemeStylesheet.
 */
class ThemePalette
{
    /**
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function derive(Color $primary, Color $background, Color $text): array
    {
        $brand = Color::parse($primary->css());

        return [
            'light' => $this->mode($primary, $background, $text),
            'dark' => $this->mode(
                new Color(max(0.72, $brand->lightness), $brand->chroma, $brand->hue),
                new Color(0.19, min(0.03, $brand->chroma * 0.25), $brand->hue),
                // A grey brand colour has no hue to tint the text with.
                new Color(0.95, min(0.01, $brand->chroma), $brand->hue),
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mode(Color $primary, Color $background, Color $text): array
    {
        // Contrast is measured on the values as they are written.
        [$primary, $background, $text] = array_map(
            fn (Color $color): Color => Color::parse($color->css()),
            [$primary, $background, $text],
        );

        $white = new Color(1.0, 0.0, 0.0);
        $black = new Color(0.0, 0.0, 0.0);
        $away = $this->mostReadable($background, $white, $black);

        $subtle = Color::parse($background->mix($text, 0.04)->css());
        $accent = Color::parse($background->mix($primary, 0.12)->css());
        $onPrimary = $this->mostReadable($primary, $white, $black, $text);

        $colors = [
            '--background' => $background,
            '--foreground' => $text,
            '--card' => $background,
            '--card-foreground' => $text,
            '--popover' => $background,
            '--popover-foreground' => $text,
            '--primary' => $primary,
            '--primary-foreground' => $onPrimary,
            '--secondary' => $subtle,
            '--secondary-foreground' => $this->mostReadable($subtle, $white, $black, $text),
            '--muted' => $subtle,
            '--muted-foreground' => $text->mix($background, 0.35)
                ->towards($away, $subtle, 4.5)
                ->towards($away, $background, 4.5),
            '--accent' => $accent,
            '--accent-foreground' => $this->mostReadable($accent, $white, $black, $text),
            '--border' => $background->mix($text, 0.12),
            '--input' => $background->mix($text, 0.5)->towards($away, $background, 3.0),
            '--ring' => $primary->towards($away, $background, 3.0),
            '--brand-text' => $primary->towards($away, $background, 4.5),
        ];

        return [
            ...array_map(fn (Color $color): string => $color->css(), $colors),
            // Gradients of primary buttons move away from the text on them.
            '--button-shade' => $onPrimary->luminance() > $primary->luminance() ? 'black' : 'white',
        ];
    }

    private function mostReadable(Color $back, Color ...$fronts): Color
    {
        usort($fronts, fn (Color $a, Color $b): int => $b->contrast($back) <=> $a->contrast($back));

        return $fronts[0];
    }
}
