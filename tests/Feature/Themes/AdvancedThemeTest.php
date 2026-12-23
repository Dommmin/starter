<?php

use App\Actions\Themes\DeleteCustomTheme;
use App\Actions\Themes\SaveCustomTheme;
use App\Data\Admin\Themes\ThemeFormData;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\CustomTheme;
use App\Models\User;
use App\Themes\Stored\StoredTheme;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeContrast;
use App\Themes\ThemeResolver;
use App\Themes\ThemeStylesheet;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** Values a client must never see; no other colour or rule looks like them. */
const HIDDEN_OVERRIDES = ['light' => ['--accent' => '#ffe7d6'], 'dark' => ['--accent' => '#3a2a1f']];
const HIDDEN_CSS = '.hidden-rule { letter-spacing: 1px }';

/** Readable colours, but the dark text is not: the look the integrator accepted. */
const WEAK_OVERRIDES = ['dark' => ['--foreground' => '#333333']];

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'inertia.ssr.enabled' => false]);
});

function themeClient(): User
{
    return User::factory()->admin()->create();
}

function themeHolder(): User
{
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);

    return $holder;
}

/** @param  array<string, mixed>  $attributes */
function advancedTheme(array $attributes = []): CustomTheme
{
    return CustomTheme::factory()->create([
        'name' => 'Bakery', 'overrides' => HIDDEN_OVERRIDES, 'custom_css' => HIDDEN_CSS, ...$attributes,
    ])->refresh();
}

/**
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function advancedForm(CustomTheme $theme, array $changes = []): array
{
    $theme = $theme->fresh();

    return ['name' => $theme->name, 'settings' => $theme->settings, 'version' => ThemeFormData::versionOf($theme), ...$changes];
}

function expectNoAdvancedValues(string $content): void
{
    foreach (['hidden-rule', 'letter-spacing', 'ffe7d6', '3a2a1f'] as $value) {
        expect($content)->not->toContain($value);
    }
}

test('the holder saves every colour and custom css', function () {
    $theme = CustomTheme::factory()->create();
    $holder = themeHolder();
    $overrides = [
        'light' => ['--accent' => '#ffe7d6', '--overlay' => 'oklch(0.2 0.01 255 / 0.6)'],
        'dark' => ['--card' => 'oklch(0.3 0.02 255)'],
    ];

    $this->actingAs($holder)
        ->put(route('admin.themes.update', $theme), advancedForm($theme, ['overrides' => $overrides, 'custom_css' => HIDDEN_CSS]))
        ->assertSessionHasNoErrors();

    expect($theme->refresh()->overrides)->toEqual($overrides)
        ->and($theme->custom_css)->toBe(HIDDEN_CSS)
        ->and($theme->updated_by)->toBe($holder->id);

    $stored = app(ThemeCatalogue::class)->make($theme);
    expect(app(ThemeStylesheet::class)->resolved($stored, 'dark')['--card'])->toBe('oklch(0.3 0.02 255)')
        ->and($stored->customCss())->toBe(HIDDEN_CSS);

    // The audit log says that they changed, not to what.
    expect(AuditLog::query()->sole()->changes)->toEqual(['overrides' => ['redacted' => true], 'custom_css' => ['redacted' => true]]);

    // The same values again, in another order, leave no trace.
    $this->put(route('admin.themes.update', $theme), advancedForm($theme, [
        'overrides' => ['dark' => $overrides['dark'], 'light' => array_reverse($overrides['light'])], 'custom_css' => HIDDEN_CSS,
    ]))->assertSessionHasNoErrors();
    expect(AuditLog::query()->count())->toBe(1);

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['overrides' => ['light' => [], 'dark' => []], 'custom_css' => '']))
        ->assertSessionHasNoErrors();
    expect($theme->refresh())->overrides->toBeNull()->custom_css->toBeNull();
});

test('a new theme of the holder starts with the values sent, or with those of the source', function () {
    $source = advancedTheme();
    $this->actingAs(themeHolder());

    $this->post(route('admin.themes.store'), ['source' => $source->slug, 'name' => 'Kept', 'settings' => []])->assertSessionHasNoErrors();
    $this->post(route('admin.themes.store'), [
        'source' => $source->slug, 'name' => 'Changed', 'settings' => [], 'overrides' => ['light' => ['--accent' => '#fff0dd']], 'custom_css' => null,
    ])->assertSessionHasNoErrors();

    $kept = CustomTheme::query()->where('name', 'Kept')->sole();
    $changed = CustomTheme::query()->where('name', 'Changed')->sole();
    expect($kept->overrides)->toEqual(HIDDEN_OVERRIDES)
        ->and($kept->custom_css)->toBe(HIDDEN_CSS)
        ->and($changed->overrides)->toEqual(['light' => ['--accent' => '#fff0dd']])
        ->and($changed->custom_css)->toBeNull();
    expectNoAdvancedValues(AuditLog::query()->get()->toJson());
});

test('overrides are parsed strictly', function (mixed $overrides, string $error) {
    $theme = CustomTheme::factory()->create();
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(themeHolder());

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['overrides' => $overrides]))->assertSessionHasErrors($error);
    $this->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => [], 'overrides' => $overrides])
        ->assertJsonValidationErrors($error);
    $this->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...advancedForm($theme, ['overrides' => $overrides])])
        ->assertSessionHasErrors($error);

    expect($theme->refresh()->getAttributes())->toBe($before)
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull()
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'text' => ['#112233', 'overrides'],
    'unknown mode' => [['sepia' => ['--accent' => '#112233']], 'overrides'],
    'a mode as text' => [['light' => '#112233'], 'overrides.light'],
    'unknown token' => [['light' => ['--shadow' => '#112233']], 'overrides.light'],
    'token of a font' => [['dark' => ['--font-sans' => '#112233']], 'overrides.dark'],
    'token of the corners' => [['light' => ['--radius' => '#112233']], 'overrides.light'],
    'colour name' => [['light' => ['--accent' => 'red']], 'overrides.light.--accent'],
    'empty colour' => [['light' => ['--accent' => '']], 'overrides.light.--accent'],
    'colour as a list' => [['light' => ['--accent' => ['#112233']]], 'overrides.light.--accent'],
    'reference' => [['light' => ['--accent' => 'var(--primary)']], 'overrides.light.--accent'],
    'transparent accent' => [['dark' => ['--accent' => 'oklch(0.5 0.1 20 / 0.5)']], 'overrides.dark.--accent'],
    'transparent hex' => [['light' => ['--overlay' => '#11223380']], 'overrides.light.--overlay'],
    'two dots in a number' => [['light' => ['--overlay' => 'oklch(0.1.2 0.1 20 / 0.5)']], 'overrides.light.--overlay'],
    'line break' => [['light' => ['--accent' => "oklch(0.5\n0.1 20)"]], 'overrides.light.--accent'],
    'css in a colour' => [['light' => ['--accent' => '#112233; } </style>']], 'overrides.light.--accent'],
]);

test('forbidden css is not saved', function (string $css) {
    $theme = CustomTheme::factory()->create();
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(themeHolder());

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['custom_css' => $css]))->assertSessionHasErrors('custom_css');
    $this->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => [], 'custom_css' => $css])->assertSessionHasErrors('custom_css');
    $this->post(route('admin.themes.draft.store'), ['source' => 'studio', 'settings' => [], 'custom_css' => $css])->assertSessionHasErrors('custom_css');

    expect($theme->refresh()->getAttributes())->toBe($before)
        ->and(CustomTheme::query()->count())->toBe(1)
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull();
})->with([
    'closing tag' => 'main {} </style>',
    'remote image' => 'main { background: url(//evil.test) }',
    'too long' => str_repeat('a', 50_001),
    'too many bytes' => str_repeat('ż', 32_768),
]);

test('a stored theme with forbidden css is not used and its css is not reported', function () {
    $theme = advancedTheme(['custom_css' => '.hidden-rule { background: url(//evil.test) }']);
    Exceptions::fake();

    expect(app(ThemeCatalogue::class)->find($theme->slug))->toBeNull();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => ! str_contains($exception->getMessage().$exception->getPrevious()?->getMessage(), 'hidden-rule'));

    // The integrator can repair it.
    $this->actingAs(themeHolder())
        ->put(route('admin.themes.update', $theme), advancedForm($theme, ['custom_css' => HIDDEN_CSS]))->assertSessionHasNoErrors();
    expect(app(ThemeCatalogue::class)->find($theme->slug))->toBeInstanceOf(StoredTheme::class);
});

test('a client save keeps overrides and custom css', function () {
    $theme = advancedTheme();
    $before = $theme->only(['overrides', 'custom_css']);

    $this->actingAs(themeClient())
        ->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Cafe', 'settings' => ['primary' => '#b4521e']]))
        ->assertSessionHasNoErrors();

    expect($theme->refresh())->name->toBe('Cafe')->settings->toBe(['primary' => '#b4521e'])
        ->and($theme->only(['overrides', 'custom_css']))->toEqual($before);
    expectNoAdvancedValues(AuditLog::query()->get()->toJson());
});

test('a client request with overrides or custom css is rejected', function (string $field, mixed $value) {
    $theme = advancedTheme();
    $before = $theme->getAttributes();
    $this->actingAs(themeClient());

    $responses = [
        $this->post(route('admin.themes.store'), ['source' => $theme->slug, 'name' => 'New', 'settings' => [], $field => $value])->assertSessionHasErrors($field),
        $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Changed', $field => $value]))->assertSessionHasErrors($field),
        $this->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => [], $field => $value])->assertJsonValidationErrors($field),
        $this->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...advancedForm($theme, [$field => $value])])->assertSessionHasErrors($field),
    ];

    foreach ($responses as $response) {
        expectNoAdvancedValues((string) $response->getContent());
    }
    expectNoAdvancedValues(session('errors')->getBag('default')->toJson());

    expect($theme->refresh()->getAttributes())->toBe($before)
        ->and(CustomTheme::query()->count())->toBe(1)
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull()
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'overrides' => ['overrides', ['light' => ['--accent' => '#112233']]],
    'the stored overrides' => ['overrides', HIDDEN_OVERRIDES],
    'empty overrides' => ['overrides', []],
    'custom css' => ['custom_css', 'main { color: red }'],
    'the stored css' => ['custom_css', HIDDEN_CSS],
    'empty css' => ['custom_css', ''],
    'contrast waiver' => ['accept_contrast', true],
    'refused waiver' => ['accept_contrast', false],
    'empty waiver' => ['accept_contrast', null],
]);

test('the save action refuses advanced values of a client by itself', function () {
    $theme = advancedTheme();
    $before = $theme->getAttributes();
    $client = themeClient();
    $save = app(SaveCustomTheme::class);

    expect(fn () => $save->update($client, $theme, 'Bakery', [], ThemeFormData::versionOf($theme), ['custom_css' => null]))->toThrow(AuthorizationException::class)
        ->and(fn () => $save->create($client, 'studio', 'New', [], ['overrides' => null]))->toThrow(AuthorizationException::class)
        ->and(fn () => $save->create($client, 'studio', 'New', [], acceptsContrast: true))->toThrow(AuthorizationException::class);

    expect($theme->refresh()->getAttributes())->toBe($before)->and(CustomTheme::query()->count())->toBe(1);
});

test('a client never receives custom css in props', function () {
    $theme = advancedTheme();
    $this->actingAs(themeClient());

    $edit = $this->get(route('admin.themes.edit', $theme))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('theme.hasReservedSettings', true)
        ->where('theme.advanced', null)
        ->where('advanced', null));
    $create = $this->get(route('admin.themes.create', ['source' => $theme->slug]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('source.hasReservedSettings', true)
        ->where('source.advanced', null)
        ->where('advanced', null));
    $index = $this->get(route('admin.themes.index'))->assertOk();
    $preview = $this->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => []])
        ->assertOk()->assertExactJsonStructure(['css', 'failures']);

    foreach ([$edit, $create, $index] as $response) {
        expectNoAdvancedValues((string) $response->getContent());
    }
    // The sample shows the computed colours, never the css.
    expect($preview->getContent())->not->toContain('hidden-rule');

    $row = collect($index->viewData('page')['props']['items'])->firstWhere('id', $theme->id);
    expect($row)->hasReservedSettings->toBeTrue()->and($row['can'])->toBe(['update' => true, 'delete' => false, 'copy' => true]);
});

test('a plain theme has no reserved settings', function () {
    $theme = CustomTheme::factory()->create(['overrides' => ['light' => [], 'dark' => []], 'custom_css' => '']);
    $this->actingAs(themeClient());

    $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page
        ->where('theme.hasReservedSettings', false)
        ->where('can.delete', true));
});

test('the holder gets the advanced values and the calculated colours', function () {
    $theme = advancedTheme(['settings' => ['primary' => '#b4521e']]);
    $this->actingAs(themeHolder());

    $props = $this->get(route('admin.themes.edit', $theme))->assertOk()->viewData('page')['props'];
    $plain = app(ThemeCatalogue::class)->make($theme->replicate()->forceFill(['slug' => $theme->slug, 'overrides' => null]));

    expect($props['theme'])->hasReservedSettings->toBeFalse()
        ->and($props['theme']['advanced'])->toEqual(['overrides' => HIDDEN_OVERRIDES, 'customCss' => HIDDEN_CSS])
        ->and($props['can']['delete'])->toBeTrue()
        ->and($props['advanced']['colors']['light'])->toHaveKeys(StoredTheme::colorTokens())
        ->and($props['advanced']['colors']['light']['--primary'])->toBe('#b4521e')
        // What the theme would have without the override.
        ->and($props['advanced']['colors']['light']['--accent'])->not->toBe('#ffe7d6')->toMatch(StoredTheme::HEX)
        ->and($props['advanced']['colors']['light']['--button-shade'])->toBe('#000000')
        ->and($props['advanced']['colors']['dark']['--button-shade'])->toBe('#ffffff')
        ->and($props['advanced']['colors']['dark']['--overlay'])->toBe(app(ThemeStylesheet::class)->resolved($plain, 'dark')['--overlay']);

    $preview = $this->postJson(route('admin.themes.draft.preview'), [
        'theme_id' => $theme->id, 'settings' => [], 'overrides' => ['light' => ['--primary' => '#1e52b4']],
    ])->assertOk()->json();
    expect($preview['css'])->toContain('--primary: #1e52b4;')
        ->and($preview['colors']['light']['--primary'])->toBe(app(ThemeContrast::class)->color('--primary', app(ThemeStylesheet::class)->baseTokens()['light'])->hex())
        // Follows the overridden colour.
        ->and($preview['colors']['light']['--brand-text'])->toBe('#1e52b4');
});

test('the groups of the editor hold every colour of the public site once, with a label', function () {
    $offered = array_merge(...array_values(StoredTheme::COLOR_GROUPS));

    expect([...$offered, ...StoredTheme::PANEL_TOKENS])
        ->toEqualCanonicalizing(array_diff(Theme::TOKENS, ['--font-sans', '--font-heading', '--radius', '--control-radius']))
        ->and(StoredTheme::colorTokens())->toEqualCanonicalizing([...$offered, ...StoredTheme::PANEL_TOKENS])
        ->and(implode(' ', $offered))->not->toContain('--chart')->not->toContain('--sidebar');

    foreach (['en', 'pl', 'de'] as $locale) {
        foreach (array_keys(StoredTheme::COLOR_GROUPS) as $group) {
            expect(Lang::hasForLocale("admin.themes.advanced.groups.{$group}", $locale))->toBeTrue("{$group} ({$locale})");
        }
        foreach ($offered as $token) {
            expect(Lang::hasForLocale('admin.themes.advanced.tokens.'.Str::camel($token), $locale))->toBeTrue("{$token} ({$locale})");
        }
    }
});

test('colours only the panel uses are not offered, but a stored one is kept until it is cleared', function () {
    $overrides = ['light' => ['--sidebar' => '#ffe7d6', '--chart-1' => '#3a2a1f'], 'dark' => ['--chart-2' => '#3a2a1f']];
    $theme = advancedTheme(['overrides' => $overrides]);
    $this->actingAs(themeHolder());

    $props = $this->get(route('admin.themes.edit', $theme))->assertOk()->viewData('page')['props'];
    expect(array_column($props['advanced']['groups'], 'id'))->toBe(['page', 'brand', 'surfaces', 'lines', 'messages'])
        ->and($props['theme']['advanced']['overrides'])->toEqual($overrides);

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Cafe', 'overrides' => $props['theme']['advanced']['overrides'], 'custom_css' => '']))
        ->assertSessionHasNoErrors();
    expect($theme->refresh())->name->toBe('Cafe')->overrides->toEqual($overrides);

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['overrides' => ['light' => [], 'dark' => []], 'custom_css' => '']))
        ->assertSessionHasNoErrors();
    expect($theme->refresh()->hasAdvancedSettings())->toBeFalse();
});

test('an invalid stored colour nobody can see in the form does not reach it', function () {
    $theme = advancedTheme(['overrides' => ['light' => ['--sidebar' => 'red', '--accent' => 'red']]]);

    $this->actingAs(themeHolder())->get(route('admin.themes.edit', $theme))
        ->assertInertia(fn (Assert $page) => $page
            ->where('theme.advanced.overrides.light', fn (Collection $light): bool => $light->all() === ['--accent' => 'red']));
});

test('poor contrast needs an explicit confirmation in the full mode', function () {
    $theme = CustomTheme::factory()->create();
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(themeHolder());
    $form = ['name' => 'Bakery', 'overrides' => WEAK_OVERRIDES];

    foreach ([[], ['accept_contrast' => false]] as $refused) {
        $this->put(route('admin.themes.update', $theme), advancedForm($theme, [...$form, ...$refused]))->assertSessionHasErrors('contrast');
        expect($theme->refresh()->getAttributes())->toBe($before);
    }

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, [...$form, 'accept_contrast' => true]))->assertSessionHasNoErrors();
    expect($theme->refresh()->overrides)->toEqual(WEAK_OVERRIDES);

    // Not remembered: the next save asks again.
    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Cafe', 'overrides' => WEAK_OVERRIDES]))
        ->assertSessionHasErrors('contrast');
    expect($theme->refresh()->name)->toBe('Bakery');
});

test('a client renames a theme accepted with weak contrast, but its changed look is checked', function () {
    $theme = advancedTheme(['overrides' => WEAK_OVERRIDES, 'settings' => ['radius' => 'none']]);
    $this->actingAs(themeClient());

    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Cafe']))->assertSessionHasNoErrors();
    expect($theme->refresh()->name)->toBe('Cafe');
    $before = $theme->getAttributes();

    // Any setting counts, also one that is no colour.
    $this->put(route('admin.themes.update', $theme), advancedForm($theme, ['name' => 'Bar', 'settings' => ['radius' => 'small']]))
        ->assertSessionHasErrors('contrast');
    expect($theme->refresh()->getAttributes())->toBe($before);
});

test('a client copy of a theme with weak contrast is checked once its look changes', function () {
    $theme = advancedTheme(['overrides' => WEAK_OVERRIDES]);
    $this->actingAs(themeClient());

    $this->post(route('admin.themes.store'), ['source' => $theme->slug, 'name' => 'Other', 'settings' => ['radius' => 'small']])
        ->assertSessionHasErrors('contrast');
    expect(CustomTheme::query()->count())->toBe(1);

    $this->post(route('admin.themes.store'), ['source' => $theme->slug, 'name' => 'Same', 'settings' => []])->assertSessionHasNoErrors();
    expect(CustomTheme::query()->where('name', 'Same')->sole())
        ->custom_css->toBe(HIDDEN_CSS)->overrides->toEqual(WEAK_OVERRIDES);
});

test('only the holder deletes a theme with advanced settings', function (array $attributes) {
    $theme = advancedTheme($attributes);
    $client = themeClient();

    $this->actingAs($client)->delete(route('admin.themes.destroy', $theme))->assertForbidden();
    expect(CustomTheme::query()->whereKey($theme->id)->exists())->toBeTrue()->and(AuditLog::query()->count())->toBe(0);

    $this->actingAs(themeHolder())->delete(route('admin.themes.destroy', $theme))->assertSessionHasNoErrors();
    expect(CustomTheme::query()->whereKey($theme->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->sole()->action)->toBe(AuditAction::ThemeDeleted);
})->with([
    'both' => [[]],
    'only css' => [['overrides' => null]],
    'only overrides' => [['custom_css' => null]],
]);

test('the delete action checks the locked row', function () {
    $theme = CustomTheme::factory()->create();
    $loaded = $theme->fresh();
    // Added after the policy looked at the theme.
    $theme->update(['custom_css' => HIDDEN_CSS]);

    expect(fn () => app(DeleteCustomTheme::class)->handle(themeClient(), $loaded))->toThrow(AuthorizationException::class)
        ->and(CustomTheme::query()->whereKey($theme->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);
});

test('a draft of the holder brings its advanced values back to the form', function () {
    $theme = CustomTheme::factory()->create();
    $this->actingAs(themeHolder())
        ->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...advancedForm($theme, ['overrides' => HIDDEN_OVERRIDES, 'custom_css' => HIDDEN_CSS])])
        ->assertSessionHasNoErrors();

    $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page
        ->where('draft.advanced.overrides.light.--accent', '#ffe7d6')
        ->where('draft.advanced.customCss', HIDDEN_CSS)
        ->where('theme.advanced.customCss', ''));
    expect($this->get('/')->assertOk()->getContent())->toContain('#ffe7d6')
        ->and($theme->refresh()->overrides)->toBeNull();
});

test('a draft loses its advanced values with the permission', function () {
    $theme = advancedTheme();
    $holder = themeHolder();
    $this->actingAs($holder)->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...advancedForm($theme, [
        'settings' => ['primary' => '#b4521e'], 'overrides' => ['light' => ['--accent' => '#abcdef']], 'custom_css' => 'main { color: red }',
    ])])->assertSessionHasNoErrors();
    expect($this->get('/')->getContent())->toContain('--accent: #abcdef;');

    $holder->revokePermissionTo(Permission::ThemesAdvanced->value);
    $this->actingAs($holder->fresh());

    // The settings of the draft stay; the advanced part is the stored one.
    $home = (string) $this->get('/')->assertInertia(fn (Assert $page) => $page->where('theme.preview', true))->getContent();
    expect($home)->not->toContain('#abcdef')->toContain('--accent: #ffe7d6;');
    $edit = $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page
        ->where('draft.settings.primary', '#b4521e')
        ->where('draft.advanced', null));
    expect($edit->getContent())->not->toContain('abcdef')->not->toContain('color: red');
});

test('a draft of a client shows the stored advanced values', function () {
    $theme = advancedTheme();
    $this->actingAs(themeClient())
        ->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...advancedForm($theme, ['settings' => ['primary' => '#b4521e']])])
        ->assertSessionHasNoErrors();

    expect(session(ThemeResolver::DRAFT_KEY))->not->toHaveKey('advanced')
        ->and($this->get('/')->getContent())->toContain('--accent: #ffe7d6;');
});
