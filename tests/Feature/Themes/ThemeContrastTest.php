<?php

use App\Themes\ThemeContrast;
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
 * base tokens, then the theme), must keep WCAG AA; the pairs are in
 * ThemeContrast.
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

test('every theme keeps AA contrast', function (string $slug, string $mode) {
    expect(app(ThemeContrast::class)->failures(themeVariables($slug, $mode)))->toBe([]);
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
