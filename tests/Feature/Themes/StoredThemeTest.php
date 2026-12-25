<?php

use App\Enums\ThemeFont;
use App\Enums\VisualDirection;
use App\Models\CustomTheme;
use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Themes\Color;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeContrast;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Vite;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'inertia.ssr.enabled' => false]);
});

/**
 * @param  array<string, mixed>  $settings
 * @param  array<string, mixed>|null  $overrides
 */
function customTheme(string $base, array $settings = [], ?array $overrides = null): CustomTheme
{
    return CustomTheme::factory()->basedOn($base)->create(['settings' => $settings, 'overrides' => $overrides]);
}

function storedTheme(CustomTheme $record): Theme
{
    return app(ThemeCatalogue::class)->find($record->slug) ?? throw new RuntimeException('The theme was skipped.');
}

/** Makes the theme the one visitors see. */
function activate(CustomTheme $record): void
{
    SiteSetting::query()->delete();
    SiteSetting::factory()->create(['theme' => $record->slug]);
    app(SiteSettingsRepository::class)->forget();
}

/**
 * @return array<string, string>
 */
function resolvedTheme(Theme $theme, string $mode): array
{
    return app(ThemeStylesheet::class)->resolved($theme, $mode);
}

test('an untouched copy looks like its base', function (string $base, string $mode) {
    $theme = storedTheme(customTheme($base));
    $original = app(ThemeRegistry::class)->find($base);

    expect(resolvedTheme($theme, $mode))->toEqual(resolvedTheme($original, $mode))
        ->and($theme->effect())->toBe($original->effect())
        ->and($theme->layout())->toBe($original->layout())
        ->and($theme->baseSlug())->toBe($base)
        ->and($theme->slug())->not->toBe($base);
})->with(['studio', 'ocean', 'holiday'])->with(['light', 'dark']);

test('chosen colours replace the whole palette of the base', function (string $mode) {
    $theme = storedTheme(customTheme('ocean', ['primary' => '#b4521e']));
    $variables = resolvedTheme($theme, $mode);
    $ocean = app(ThemeRegistry::class)->find('ocean')->tokens()[$mode];
    $kept = '/^--(chart-|destructive|sidebar|font-|radius|control-radius)/';

    foreach ($ocean as $token => $value) {
        // The untouched background and text of the light mode come from the base.
        if (preg_match($kept, $token) === 1) {
            expect($variables[$token])->toBe($value, $token);
        } elseif ($mode === 'dark' || ! in_array($token, ['--background', '--foreground', '--card', '--card-foreground', '--popover', '--popover-foreground'], true)) {
            expect($variables[$token])->not->toBe($value, $token);
        }
    }

    expect(app(ThemeContrast::class)->failures($variables))->toBe([]);
})->with(['light', 'dark']);

test('the chosen colours are the ones of the light mode', function () {
    $variables = resolvedTheme(storedTheme(customTheme('ocean', [
        'primary' => '#b4521e', 'background' => '#fffaf3', 'text' => '#2a1c12',
    ])), 'light');
    $contrast = app(ThemeContrast::class);

    expect($contrast->color('--primary', $variables)->hex())->toBe('#b4521e')
        ->and($contrast->color('--background', $variables)->hex())->toBe('#fffaf3')
        ->and($contrast->color('--foreground', $variables)->hex())->toBe('#2a1c12');
});

test('fonts, corners and effect change without touching the colours', function (string $base) {
    $theme = storedTheme(customTheme($base, [
        'headingFont' => 'fraunces', 'bodyFont' => 'space-grotesk', 'radius' => 'none', 'effect' => 'none',
    ]));
    $changed = array_flip(['--font-sans', '--font-heading', '--radius', '--control-radius']);
    $original = app(ThemeRegistry::class)->find($base);

    foreach (['light', 'dark'] as $mode) {
        $variables = resolvedTheme($theme, $mode);

        expect($variables)->toMatchArray([
            '--font-heading' => ThemeFont::Fraunces->stack(),
            '--font-sans' => ThemeFont::SpaceGrotesk->stack(),
            '--radius' => '0rem',
            '--control-radius' => '0rem',
        ])->and(array_diff_key($variables, $changed))
            ->toEqual(array_diff_key(resolvedTheme($original, $mode), $changed));
    }

    expect($theme->effect())->toBeNull();
})->with(['studio', 'ocean']);

test('a chosen layout replaces the shape of the base and keeps its colours', function (string $mode) {
    $base = resolvedTheme(app(ThemeRegistry::class)->find('glass'), $mode);
    $theme = storedTheme(customTheme('glass', ['layout' => 'industrial']));
    $variables = resolvedTheme($theme, $mode);
    $shape = array_flip(['--font-sans', '--font-heading', '--radius', '--control-radius']);

    expect($theme->layout())->toBe(VisualDirection::Industrial)
        ->and($variables['--radius'])->toBe('0rem')
        ->and($variables['--font-heading'])->toContain('Barlow Condensed')
        ->and(array_diff_key($variables, $shape))->toEqual(array_diff_key($base, $shape));
})->with(['light', 'dark']);

test('a font or corner chosen by the author beats the layout', function () {
    $variables = resolvedTheme(storedTheme(customTheme('glass', [
        'layout' => 'industrial', 'headingFont' => 'fraunces', 'radius' => 'large',
    ])), 'light');

    expect($variables['--font-heading'])->toBe(ThemeFont::Fraunces->stack())
        ->and($variables['--font-sans'])->toContain('IBM Plex Sans')
        ->and($variables['--radius'])->toBe('1.1rem');
});

test('a layout without fonts keeps those of the base', function () {
    $base = resolvedTheme(app(ThemeRegistry::class)->find('ocean'), 'light');
    $variables = resolvedTheme(storedTheme(customTheme('ocean', ['layout' => 'clinic'])), 'light');

    expect($variables['--font-heading'])->toBe($base['--font-heading'])
        ->and($variables['--radius'])->toBe('1rem');
});

test('a chosen layout leaves the decoration of the base and keeps its effect', function () {
    Lang::addLines(['storefront/ocean.common.brand.name' => 'Copy of the ocean theme'], 'en');
    $record = customTheme('ocean', ['layout' => 'editorial']);
    activate($record);
    $html = (string) $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('theme.effect', 'bubbles')
        ->where('i18n.messages.common.brand.name', 'Copy of the ocean theme'))->getContent();

    expect($html)->toContain("data-theme=\"{$record->slug}\"")
        ->toContain('data-direction="editorial"')
        ->toContain("html[data-theme='{$record->slug}']")
        ->not->toContain("html[data-theme='ocean']")
        // The second one only draws the bubbles: its other rules need the slug of the base.
        ->and(app(SiteSettingsRepository::class)->appearance()->themeStylesheets)->toBe([
            'resources/css/compositions/editorial.css', 'resources/css/themes/ocean.css',
        ]);
});

test('without an effect only the layout is loaded', function () {
    $theme = storedTheme(customTheme('glass', ['layout' => 'clinic']));

    expect(app(ThemeCatalogue::class)->stylesheets($theme))->toBe(['resources/css/compositions/clinic.css']);
});

test('the panel never takes the chosen layout', function () {
    activate(customTheme('studio', ['layout' => 'editorial']));

    $html = $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk()->getContent();

    expect($html)->toContain('data-surface="admin"')->not->toContain('data-direction=');
});

test('every font of a custom theme is hosted', function () {
    $config = (string) file_get_contents(base_path('vite.config.ts'));

    foreach (ThemeFont::cases() as $font) {
        expect($config)->toContain("bunny('{$font->family()}'");
    }
});

test('an override of one mode leaves the other as it was', function () {
    $settings = ['primary' => '#b4521e'];
    $before = storedTheme(customTheme('ocean', $settings));
    $theme = storedTheme(customTheme('ocean', $settings, [
        'light' => ['--accent' => '#112233', '--button-shade' => '#000000'],
        'dark' => ['--overlay' => 'oklch(0.1 0.01 255 / 0.7)'],
    ]));

    expect(resolvedTheme($theme, 'light'))->toEqual(['--accent' => '#112233', '--button-shade' => '#000000'] + resolvedTheme($before, 'light'))
        ->and(resolvedTheme($theme, 'dark'))->toEqual(['--overlay' => 'oklch(0.1 0.01 255 / 0.7)'] + resolvedTheme($before, 'dark'));

    $tokens = $theme->tokens();
    expect(array_keys($tokens['dark']))->toEqualCanonicalizing(array_keys($tokens['light']));
});

/**
 * Every token of a mode as the browser computes it from the printed rules:
 * `:root`, `.dark`, `html[data-theme]`, `html.dark[data-theme]`, from the least
 * specific to the most, and then var().
 *
 * @param  'light'|'dark'  $mode
 * @return array<string, string>
 */
function cascadedTheme(Theme $theme, string $mode): array
{
    $stylesheet = app(ThemeStylesheet::class);
    $css = $stylesheet->css($theme);
    $variables = $stylesheet->baseTokens()['light'];
    $rules = ['light' => '/^html\[data-theme=.*?\{ (.*) \}$/m', 'dark' => '/^html\.dark\[data-theme=.*?\{ (.*) \}$/m'];

    if ($mode === 'dark') {
        $variables = [...$variables, ...$stylesheet->baseTokens()['dark']];
    }

    foreach ($mode === 'dark' ? ['light', 'dark'] : ['light'] as $rule) {
        preg_match($rules[$rule], $css, $block);
        preg_match_all('/(--[a-z0-9-]+): ([^;]+);/', $block[1] ?? '', $declarations, PREG_SET_ORDER);
        $variables = [...$variables, ...array_column($declarations, 2, 1)];
    }

    return array_map(function (string $value) use ($variables): string {
        while (preg_match('/var\((--[a-z0-9-]+)\)/', $value, $reference) === 1) {
            $value = str_replace($reference[0], $variables[$reference[1]], $value);
        }

        return $value;
    }, $variables);
}

test('an override of one mode never shows in the other', function (string $token, string $mode) {
    $other = $mode === 'light' ? 'dark' : 'light';
    $theme = storedTheme(customTheme('studio', [], [$mode => [$token => '#123456']]));
    $studio = cascadedTheme(app(ThemeRegistry::class)->find('studio'), $other);

    expect(array_intersect_key(cascadedTheme($theme, $other), $studio))->toEqual($studio)
        ->and(cascadedTheme($theme, $mode)[$token])->toBe('#123456');
})->with(['--foreground', '--background', '--accent', '--primary', '--secondary', '--surface-emphasis'])->with(['light', 'dark']);

test('a token follows its source where the source is overridden', function () {
    $theme = storedTheme(customTheme('studio', [], [
        'light' => ['--surface-subtle' => '#eeeeee', '--accent' => '#ddeeff'],
        'dark' => ['--muted' => '#223344'],
    ]));

    expect(cascadedTheme($theme, 'light'))->toMatchArray(['--surface-subtle' => '#eeeeee', '--brand-subtle' => '#ddeeff'])
        ->and(cascadedTheme($theme, 'dark')['--surface-subtle'])->toBe('#223344');
});

test('a theme that sets only a background keeps the dark emphasis block', function () {
    $theme = new class extends Theme
    {
        public function slug(): string
        {
            return 'partial';
        }

        public function tokens(): array
        {
            return ['light' => ['--background' => '#ffffff'], 'dark' => ['--background' => '#101010']];
        }
    };
    $dark = cascadedTheme($theme, 'dark');
    $studio = cascadedTheme(app(ThemeRegistry::class)->find('studio'), 'dark');

    expect($dark['--surface-emphasis-foreground'])->toBe($studio['--surface-emphasis-foreground'])
        ->and($dark['--surface-emphasis'])->toBe($studio['--surface-emphasis']);
});

test('themes read in a transaction that is rolled back are forgotten', function () {
    $record = customTheme('ocean');

    try {
        DB::transaction(function () use ($record): void {
            $record->update(['base_theme' => 'purple']);
            expect(storedTheme($record)->baseSlug())->toBe('purple')
                ->and(Cache::has(ThemeCatalogue::CACHE_KEY))->toBeFalse();

            throw new RuntimeException('roll back');
        });
    } catch (RuntimeException) {
        // Expected.
    }

    expect(storedTheme($record)->baseSlug())->toBe('ocean')
        ->and(Cache::has(ThemeCatalogue::CACHE_KEY))->toBeTrue();
});

test('the decoration stylesheet comes before the tokens of the theme', function () {
    $hotFile = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($hotFile, 'http://vite.test');
    $this->withVite();
    Vite::useHotFile($hotFile);
    activate(customTheme('ocean', ['primary' => '#b4521e']));

    try {
        $html = (string) $this->get('/')->assertOk()->getContent();
    } finally {
        unlink($hotFile);
    }

    // Both set `--button-shade` with the same specificity, so the later one wins.
    $stylesheet = strpos($html, 'href="http://vite.test/resources/css/themes/ocean.css"');
    $tokens = strpos($html, "html[data-theme='ocean']");
    expect($stylesheet)->toBeInt()->and($tokens)->toBeInt()->toBeGreaterThan($stylesheet);
});

test('the document keeps the decoration of the base', function () {
    Lang::addLines(['storefront/ocean.common.brand.name' => 'Copy of the ocean theme'], 'en');
    $record = customTheme('ocean', ['primary' => '#b4521e']);
    activate($record);

    $response = $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('theme', ['slug' => $record->slug, 'effect' => 'bubbles', 'preview' => false, 'editUrl' => null])
        ->where('i18n.messages.common.brand.name', 'Copy of the ocean theme'));
    $css = app(ThemeStylesheet::class)->css(storedTheme($record));

    expect($css)->toContain("html[data-theme='ocean']")
        ->and($response->getContent())->toContain('data-theme="ocean"')->toContain($css)
        ->toContain('--primary: '.Color::parse('#b4521e')->css().';')
        ->and(app(SiteSettingsRepository::class)->appearance()->themeStylesheets)->toBe(['resources/css/themes/ocean.css']);
});

test('an effect of another theme brings the stylesheet that draws it', function () {
    activate(customTheme('ocean', ['effect' => 'snow']));

    expect(app(SiteSettingsRepository::class)->appearance())
        ->themeEffect->toBe('snow')
        ->themeStylesheets->toBe(['resources/css/themes/ocean.css', 'resources/css/themes/holiday.css']);
});

test('a broken stored theme falls back and is reported', function (array $attributes) {
    Exceptions::fake();
    activate(CustomTheme::factory()->create($attributes));

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toContain('data-theme="studio"')->not->toContain('evil.test');
    // Once, although the appearance is read several times per request.
    Exceptions::assertReportedCount(1);
})->with([
    'removed base theme' => [['base_theme' => 'removed']],
    'another custom theme as base' => [['base_theme' => 'custom-aaaaaaaa']],
    'unknown setting' => [['settings' => ['shadow' => 'large']]],
    'colour that is not hex' => [['settings' => ['primary' => 'red; } </style><script src=//evil.test>']]],
    'colour with a line break' => [['settings' => ['primary' => "#b4521e\n"]]],
    'colour that is not a string' => [['settings' => ['primary' => ['#b4521e']]]],
    'unknown font' => [['settings' => ['bodyFont' => 'Comic Sans']]],
    'unknown radius' => [['settings' => ['radius' => 'huge']]],
    'unknown effect' => [['settings' => ['effect' => 'fire']]],
    'unknown layout' => [['settings' => ['layout' => 'magazine']]],
    'unknown token' => [['overrides' => ['light' => ['--removed' => '#112233'], 'dark' => []]]],
    'token that is not a colour' => [['overrides' => ['light' => ['--radius' => '#112233'], 'dark' => []]]],
    'remote image as a colour' => [['overrides' => ['light' => ['--background' => 'image-set("//evil.test/x.png" 1x)'], 'dark' => []]]],
    'unknown mode' => [['overrides' => ['print' => ['--background' => '#112233']]]],
]);

test('a broken theme does not hide the others', function () {
    Exceptions::fake();
    CustomTheme::factory()->create(['base_theme' => 'removed']);
    $valid = customTheme('ocean');

    expect(array_keys(app(ThemeCatalogue::class)->all()))
        ->toBe([...array_keys(app(ThemeRegistry::class)->all()), $valid->slug]);
});

test('pages work before the table exists', function () {
    Exceptions::fake();
    SiteSetting::factory()->create(['theme' => 'custom-aaaaaaaa']);
    DB::beforeExecuting(function (string $query): void {
        throw_if(str_contains($query, 'custom_themes'), RuntimeException::class, 'no such table');
    });

    expect($this->get('/')->assertOk()->getContent())->toContain('data-theme="studio"');
    Exceptions::assertReportedCount(1);
    // The failure is not remembered.
    expect(Cache::has(ThemeCatalogue::CACHE_KEY))->toBeFalse();
});

test('changing the active theme refreshes open pages and the page cache', function (array $settings) {
    config([
        'responsecache.enabled' => true,
        'cache.stores.responses' => ['driver' => 'array', 'serialize' => false],
    ]);
    $record = customTheme('ocean', ['primary' => '#b4521e']);
    activate($record);
    $before = $this->get('/')->viewData('page')['version'];
    Cache::store('responses')->put('stored-page', 'old');

    $record->update(['settings' => $settings]);

    expect(Cache::store('responses')->has('stored-page'))->toBeFalse()
        ->and($this->get('/')->viewData('page')['version'])->not->toBe($before);
})->with([
    'colour' => [['primary' => '#1e52b4']],
    'effect' => [['primary' => '#b4521e', 'effect' => 'none']],
    'layout' => [['primary' => '#b4521e', 'layout' => 'clinic']],
]);

test('a write without model events, as in the seeders, is visible at once', function () {
    $record = customTheme('ocean');
    expect(app(ThemeCatalogue::class)->find($record->slug)?->baseSlug())->toBe('ocean');

    Model::withoutEvents(fn () => $record->update(['base_theme' => 'purple']));
    expect(app(ThemeCatalogue::class)->find($record->slug)?->baseSlug())->toBe('purple');

    Model::withoutEvents(fn () => $record->delete());
    expect(app(ThemeCatalogue::class)->find($record->slug))->toBeNull();
});

test('a stored theme can be chosen in the site settings', function () {
    $admin = User::factory()->admin()->create();
    $record = CustomTheme::factory()->basedOn('ocean')->create(['name' => 'Bakery']);

    $this->actingAs($admin)->get(route('admin.site-settings.edit'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('themes', [...array_keys(app(ThemeRegistry::class)->all()), $record->slug])
            ->where("themeNames.{$record->slug}", 'Bakery')
            ->where('themeNames.ocean', __('admin.themes.ocean.name'))
            ->missing("themeDescriptions.{$record->slug}")
            ->where("themeEffects.{$record->slug}", 'bubbles'));

    $this->actingAs($admin)->put(route('admin.site-settings.update'), themeSettingsPayload($record->slug))
        ->assertSessionHasNoErrors();

    expect(SiteSetting::query()->value('theme'))->toBe($record->slug);
    $this->actingAs($admin)->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('activeTheme', $record->slug));
});

test('settings with a broken theme can still be saved', function () {
    Exceptions::fake();
    $admin = User::factory()->admin()->create();
    $record = CustomTheme::factory()->create(['base_theme' => 'removed']);
    $other = CustomTheme::factory()->create(['base_theme' => 'removed']);
    $settings = SiteSetting::factory()->create(['theme' => $record->slug]);
    $payload = ['updated_at' => $settings->updated_at->toIso8601String()];

    $this->actingAs($admin)->put(route('admin.site-settings.update'), themeSettingsPayload($other->slug, $payload))
        ->assertSessionHasErrors('theme');
    $this->actingAs($admin)->put(route('admin.site-settings.update'), themeSettingsPayload($record->slug, $payload))
        ->assertSessionHasNoErrors();

    expect($settings->refresh())->site_name->toBe('Bakery')->theme->toBe($record->slug);
});

test('a stored theme can be previewed', function () {
    $admin = User::factory()->admin()->create();
    $record = customTheme('ocean', ['primary' => '#b4521e']);

    $this->actingAs($admin)->post(route('admin.themes.preview.store'), ['theme' => $record->slug])
        ->assertSessionHasNoErrors();
    expect(session(ThemeResolver::PREVIEW_KEY))->toBe($record->slug);

    $this->actingAs($admin)->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('theme', ['slug' => $record->slug, 'effect' => 'bubbles', 'preview' => true, 'editUrl' => null]));
    expect($this->actingAs($admin)->get(route('admin.themes.styles'))->getContent())
        ->toContain("[data-theme='{$record->slug}'][data-mode='light']")
        ->toContain("[data-theme='{$record->slug}'][data-mode='dark']");
});

test('the admin surface keeps its look', function () {
    $record = customTheme('ocean', ['primary' => '#b4521e']);
    activate($record);

    $html = (string) $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.index'))->assertOk()->assertSee('data-surface="admin"', false)->getContent();
    preg_match_all("/^.*\[data-theme='.*$/m", $html, $rules);

    // Every rule of the theme leaves the admin surface out.
    expect($rules[0])->toHaveCount(2)
        ->each->toContain("[data-theme='ocean']:where(:not([data-surface='admin']))");
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function themeSettingsPayload(string $theme, array $overrides = []): array
{
    return [
        'updated_at' => null,
        'site_name' => 'Bakery',
        'default_theme' => 'system',
        'contact_auto_reply' => false,
        'announcement_enabled' => false,
        'announcement_tone' => 'info',
        'translations' => ['en' => ['tagline' => 'Fresh bread'], 'pl' => ['tagline' => ''], 'de' => ['tagline' => '']],
        'theme' => $theme,
        ...$overrides,
    ];
}
