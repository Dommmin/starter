<?php

use App\Enums\VisualDirection;
use App\Services\Localization\LocalizationConfig;
use App\Themes\ThemeRegistry;
use Illuminate\Support\Facades\Lang;

test('every theme ships a stylesheet that brings its composition and fonts', function () {
    $shared = (string) file_get_contents(base_path('vite.config.ts'));
    $failures = [];

    foreach (app(ThemeRegistry::class)->all() as $slug => $theme) {
        $path = resource_path("css/themes/{$slug}.css");
        $css = is_file($path) ? (string) file_get_contents($path) : '';

        if ($css === '') {
            $failures[] = "{$slug}: no stylesheet";
        }

        $direction = $theme->layout();

        if ($direction !== VisualDirection::Default && ! str_contains($css, "@import '../compositions/{$direction->value}.css';")) {
            $failures[] = "{$slug}: does not import the {$direction->value} composition";
        }

        // The first family of a font token is the one the theme has to bring.
        foreach (['--font-sans', '--font-heading'] as $token) {
            if (preg_match("/^'([^']+)'/", $theme->tokens()['light'][$token] ?? '', $family) !== 1) {
                continue;
            }

            if (! str_contains($css, "font-family: '{$family[1]}';") && ! str_contains($shared, "bunny('{$family[1]}'")) {
                $failures[] = "{$slug}: {$family[1]} is not declared";
            }
        }

        preg_match_all("/url\('\.\.\/\.\.\/fonts\/([^']+)'\)/", $css, $files);

        foreach ($files[1] as $file) {
            if (! is_file(resource_path("fonts/{$file}"))) {
                $failures[] = "{$slug}: missing font file {$file}";
            }
        }
    }

    expect($failures)->toBe([]);
});

test('every theme has a name and a description in every language', function () {
    $localization = app(LocalizationConfig::class);
    $locales = array_unique([...$localization->getPublicLocales(), ...$localization->getAdminLocales()]);
    $missing = [];

    foreach (array_keys(app(ThemeRegistry::class)->all()) as $slug) {
        foreach ($locales as $locale) {
            foreach (['name', 'description'] as $field) {
                if (! Lang::has("admin.themes.{$slug}.{$field}", $locale, false)) {
                    $missing[] = "{$locale}: admin.themes.{$slug}.{$field}";
                }
            }
        }
    }

    expect($missing)->toBe([]);
});

test('a theme name kept in its own file reaches the panel catalog', function (string $locale) {
    $file = lang_path("{$locale}/themes/forma.php");

    expect($file)->toBeFile()
        ->and(trans('admin.themes.forma', [], $locale))->toBe(require $file);
})->with(['pl', 'en', 'de']);
