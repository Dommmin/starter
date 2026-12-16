<?php

use App\Themes\ThemeRegistry;
use App\Themes\ThemeStylesheet;
use App\Themes\ThemeValidator;

/**
 * Datasets are built before the application boots, hence no container.
 *
 * @return list<string>
 */
function themeSlugs(): array
{
    return array_keys((new ThemeRegistry(new ThemeValidator))->all());
}

/**
 * Every theme, light and dark, resolved the way the browser sees it (app.css
 * base tokens, then the theme), must keep WCAG AA: 4.5:1 for text, 3:1 for
 * field borders and the focus ring.
 */
function themeCatalogue(): array
{
    return app(ThemeRegistry::class)->all();
}

/**
 * @return array<string, string>
 */
function themeVariables(string $slug, string $mode): array
{
    return app(ThemeStylesheet::class)->resolved(themeCatalogue()[$slug], $mode);
}

/**
 * @param  array<string, string>  $variables
 */
function themeNumber(string $value, array $variables): float
{
    $value = preg_replace_callback('/var\((--[a-z0-9-]+)\)/', fn (array $m): string => $variables[$m[1]], $value);

    while (preg_match('/calc\(([^()]*)\)/', $value, $m)) {
        preg_match('/^\s*(-?[\d.]+)\s*([+-])\s*(-?[\d.]+)\s*$/', $m[1], $parts);
        $result = $parts[2] === '+' ? $parts[1] + $parts[3] : $parts[1] - $parts[3];
        $value = str_replace($m[0], (string) $result, $value);
    }

    return str_ends_with(trim($value), '%') ? ((float) $value) / 100 : (float) $value;
}

/**
 * Relative luminance of a token that holds an `oklch()` value or points at one.
 *
 * @param  array<string, string>  $variables
 */
function themeLuminance(string $token, array $variables): float
{
    $value = preg_replace('/\s+/', ' ', $variables[$token]);

    while (preg_match('/^var\((--[a-z0-9-]+)\)$/', $value, $m)) {
        $value = preg_replace('/\s+/', ' ', $variables[$m[1]]);
    }

    $atom = 'calc\((?:[^()]|\([^()]*\))*\)|var\([^)]*\)|[^\s)]+';
    expect(preg_match("/^oklch\\(\\s*({$atom})\\s+({$atom})\\s+({$atom})\\s*\\)$/", $value, $m))
        ->toBe(1, "{$token} must be an opaque oklch() colour, got: {$value}");

    [$lightness, $chroma, $hue] = [themeNumber($m[1], $variables), themeNumber($m[2], $variables), themeNumber($m[3], $variables)];
    [$a, $b] = [$chroma * cos(deg2rad($hue)), $chroma * sin(deg2rad($hue))];

    $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
    $mid = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
    $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

    [$red, $green, $blue] = array_map(
        fn (float $channel): float => min(1.0, max(0.0, $channel)),
        [
            4.0767416621 * $l - 3.3077115913 * $mid + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $mid - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $mid + 1.7076147010 * $s,
        ],
    );

    return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
}

const THEME_TEXT_PAIRS = [
    ['--foreground', '--background'],
    ['--card-foreground', '--card'],
    ['--popover-foreground', '--popover'],
    ['--primary-foreground', '--primary'],
    ['--secondary-foreground', '--secondary'],
    ['--muted-foreground', '--background'],
    ['--muted-foreground', '--muted'],
    ['--muted-foreground', '--card'],
    ['--accent-foreground', '--accent'],
    ['--destructive-foreground', '--destructive'],
    ['--brand-text', '--background'],
    ['--status-danger', '--background'],
    ['--status-warning', '--background'],
    ['--status-info', '--background'],
];

const THEME_EDGE_PAIRS = [
    ['--input', '--background'],
    ['--ring', '--background'],
];

test('every theme keeps AA contrast', function (string $slug, string $mode) {
    $variables = themeVariables($slug, $mode);
    $failures = [];

    foreach ([[THEME_TEXT_PAIRS, 4.5], [THEME_EDGE_PAIRS, 3.0]] as [$pairs, $minimum]) {
        foreach ($pairs as [$front, $back]) {
            $values = [themeLuminance($front, $variables), themeLuminance($back, $variables)];
            $ratio = (max($values) + 0.05) / (min($values) + 0.05);

            if ($ratio < $minimum) {
                $failures[] = sprintf('%s on %s: %.2f < %.1f', $front, $back, $ratio, $minimum);
            }
        }
    }

    expect($failures)->toBe([]);
})->with(themeSlugs())->with(['light', 'dark']);

test('the contrast dataset covers every registered theme', function () {
    expect(array_keys(themeCatalogue()))->toEqualCanonicalizing(themeSlugs());
});

test('button gradients of a theme only move away from the text colour', function (string $slug) {
    $css = (string) file_get_contents(resource_path("css/themes/{$slug}.css"));
    preg_match_all("/\[data-variant='primary'\](?::hover)? \{.*?background-image:(.*?);/s", $css, $gradients);

    expect($gradients[1])->not->toBeEmpty()
        ->each->not->toMatch('/\b(white|black)\b|--[a-z]+-(rose|foam|shallow|gold)/');
})->with(themeSlugs());
