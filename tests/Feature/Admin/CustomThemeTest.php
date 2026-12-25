<?php

use App\Actions\Settings\UpdateSiteSettings;
use App\Actions\Themes\DeleteCustomTheme;
use App\Actions\Themes\SaveCustomTheme;
use App\Data\Admin\Themes\ThemeFormData;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\CustomTheme;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeResolver;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/** Readable in both modes on the studio theme. */
const READABLE = ['primary' => '#b4521e', 'background' => '#fffaf3', 'text' => '#2a1c12'];

/** Grey text on an almost white background. */
const UNREADABLE = ['background' => '#ffffff', 'text' => '#cccccc'];

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'inertia.ssr.enabled' => false]);
});

/**
 * The form of a theme as the edit screen would send it back.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function themeForm(CustomTheme $theme, array $overrides = []): array
{
    $theme = CustomTheme::query()->findOrFail($theme->id);

    return [
        'name' => $theme->name,
        'settings' => $theme->settings,
        'version' => ThemeFormData::versionOf($theme),
        ...$overrides,
    ];
}

/**
 * The same form sent to be tried on the site.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function themeDraft(CustomTheme $theme, array $overrides = []): array
{
    return ['theme_id' => $theme->id, ...themeForm($theme, $overrides)];
}

/** Makes the theme the one visitors see. */
function publishTheme(string $slug): void
{
    SiteSetting::query()->delete();
    SiteSetting::factory()->create(['theme' => $slug]);
    app(SiteSettingsRepository::class)->forget();
}

/** @param  list<Permission>  $permissions */
function themeAccount(array $permissions): User
{
    $role = Role::create(['name' => 'Theme role']);
    $role->syncPermissions([Permission::PanelAccess->value, ...array_column($permissions, 'value')]);

    return User::factory()->create()->assignRole($role);
}

/** The primary colour the document of this response declares for the light mode. */
function documentPrimary(TestResponse $response): string
{
    preg_match("/html\[data-theme='[a-z-]+'\][^{]*\{.*?--primary: ([^;]+);/", (string) $response->getContent(), $found);

    return $found[1] ?? throw new RuntimeException('The document declares no theme colours.');
}

function primaryOf(string $slug): string
{
    return app(ThemeCatalogue::class)->find($slug)->tokens()['light']['--primary'];
}

test('an administrator copies a theme and changes its colours', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.themes.store'), ['source' => 'ocean', 'name' => '  Bakery  ', 'settings' => []])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.themes.edit', CustomTheme::query()->sole()));

    $theme = CustomTheme::query()->sole();
    expect($theme)->name->toBe('Bakery')->base_theme->toBe('ocean')->settings->toBe([])->updated_by->toBe($admin->id)
        ->and($theme->slug)->toMatch(CustomTheme::SLUG_PATTERN);

    $settings = ['primary' => '#b4521e', 'headingFont' => 'fraunces', 'radius' => 'small', 'effect' => 'none', 'layout' => 'editorial'];
    $this->actingAs($admin)
        ->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => [...$settings, 'text' => null, 'bodyFont' => '']]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.themes.edit', $theme));

    // A cleared setting is not stored: it follows the base theme.
    expect($theme->refresh()->settings)->toEqual($settings)
        ->and(app(ThemeCatalogue::class)->find($theme->slug)?->effect())->toBeNull();
});

test('every theme of the code can be copied unchanged', function () {
    $this->actingAs(User::factory()->admin()->create());

    foreach (array_keys(app(ThemeRegistry::class)->all()) as $slug) {
        $this->post(route('admin.themes.store'), ['source' => $slug, 'name' => "Copy of {$slug}", 'settings' => []])
            ->assertSessionHasNoErrors();
    }

    expect(CustomTheme::query()->orderBy('id')->pluck('base_theme')->all())->toBe(array_keys(app(ThemeRegistry::class)->all()));
});

test('a layout is offered back by the form of the theme and of its copy', function () {
    $theme = CustomTheme::factory()->create(['settings' => ['layout' => 'editorial']]);
    $broken = CustomTheme::factory()->create(['settings' => ['layout' => 'magazine']]);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page->where('theme.settings.layout', 'editorial'));
    $this->get(route('admin.themes.create', ['source' => $theme->slug]))->assertInertia(fn (Assert $page) => $page->where('source.settings.layout', 'editorial'));
    $this->get(route('admin.themes.edit', $broken))->assertInertia(fn (Assert $page) => $page->where('theme.settings.layout', null));
});

test('a copy of a custom theme keeps what the form does not show', function () {
    $hidden = [
        'overrides' => ['light' => ['--accent' => '#ffe7d6'], 'dark' => []],
        'custom_css' => '.hero { letter-spacing: 1px }',
    ];
    $source = CustomTheme::factory()->basedOn('ocean')->create([...$hidden, 'settings' => ['primary' => '#b4521e']]);
    $this->actingAs(User::factory()->admin()->create());

    $page = $this->get(route('admin.themes.create', ['source' => $source->slug]))->assertOk();
    expect($page->getContent())->not->toContain('letter-spacing')->not->toContain('ffe7d6');

    $this->post(route('admin.themes.store'), ['source' => $source->slug, 'name' => 'Second', 'settings' => ['primary' => '#1e52b4']])
        ->assertSessionHasNoErrors();

    $copy = CustomTheme::query()->where('name', 'Second')->sole();
    expect($copy)->base_theme->toBe('ocean')->settings->toBe(['primary' => '#1e52b4'])
        ->custom_css->toBe($hidden['custom_css'])
        ->and($copy->overrides)->toEqual($hidden['overrides'])
        ->and($copy->slug)->not->toBe($source->slug);
});

test('an update keeps the base theme, the slug and the advanced fields', function () {
    $theme = CustomTheme::factory()->basedOn('ocean')->create([
        'overrides' => ['light' => ['--accent' => '#ffe7d6'], 'dark' => []],
        'custom_css' => '.hero { letter-spacing: 1px }',
    ]);
    $slug = $theme->slug;
    $this->actingAs(User::factory()->admin()->create());

    expect($this->get(route('admin.themes.edit', $theme))->assertOk()->getContent())
        ->not->toContain('letter-spacing')->not->toContain('ffe7d6');

    $this->put(route('admin.themes.update', $theme), themeForm($theme, [
        'settings' => ['primary' => '#b4521e'], 'slug' => 'custom-aaaaaaaa', 'base_theme' => 'purple',
    ]))->assertSessionHasNoErrors();

    expect($theme->refresh())->slug->toBe($slug)->base_theme->toBe('ocean')
        ->custom_css->toBe('.hero { letter-spacing: 1px }')
        ->settings->toBe(['primary' => '#b4521e'])
        ->and($theme->overrides)->toEqual(['light' => ['--accent' => '#ffe7d6'], 'dark' => []]);
});

test('advanced fields are refused, not dropped', function (string $field, mixed $value) {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery']);
    $this->actingAs(User::factory()->admin()->create());

    $this->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => [], $field => $value])
        ->assertSessionHasErrors($field);
    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['name' => 'Changed', $field => $value]))
        ->assertSessionHasErrors($field);
    $this->postJson(route('admin.themes.draft.preview'), ['source' => 'studio', 'settings' => [], $field => $value])
        ->assertJsonValidationErrors($field);

    expect(CustomTheme::query()->pluck('name')->all())->toBe(['Bakery']);
})->with([
    'overrides' => ['overrides', ['light' => ['--accent' => '#112233']]],
    'empty overrides' => ['overrides', []],
    'custom css' => ['custom_css', 'body { color: red }'],
    'cleared custom css' => ['custom_css', ''],
    'contrast waiver' => ['accept_contrast', false],
]);

test('poor contrast blocks saving', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => READABLE]);
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(User::factory()->admin()->create());

    $this->from(route('admin.themes.edit', $theme))
        ->put(route('admin.themes.update', $theme), themeForm($theme, ['name' => 'Changed', 'settings' => UNREADABLE]))
        ->assertRedirect(route('admin.themes.edit', $theme))
        ->assertSessionHasErrors('contrast');

    expect($theme->refresh()->getAttributes())->toBe($before)
        ->and(AuditLog::query()->count())->toBe(0);

    // The page gets the pairs as data, next to the message.
    $flash = $this->get(route('admin.themes.edit', $theme))->assertOk()->viewData('page')['flash'];
    $pair = collect($flash['contrastFailures'])->firstWhere('front', '--foreground');
    expect($pair)->mode->toBe('light')->back->toBe('--background')->minimum->toEqual(4.5)
        ->and($pair['ratio'])->toBeLessThan(2.0);

    $this->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => UNREADABLE])
        ->assertSessionHasErrors('contrast');
    expect(CustomTheme::query()->count())->toBe(1);
});

test('contrast counts the stored overrides of the dark mode', function () {
    $theme = CustomTheme::factory()->create(['overrides' => ['light' => [], 'dark' => ['--foreground' => '#333333']]]);

    $failures = $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => []])
        ->assertOk()->json('failures');

    expect(array_unique(array_column($failures, 'mode')))->toBe(['dark']);

    // Without a change of the look only the name would be saved (AdvancedThemeTest).
    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => ['radius' => 'none']]))->assertSessionHasErrors('contrast');
});

test('invalid colours, fonts and effects are rejected', function (array $settings, string $error) {
    $this->actingAs(User::factory()->admin()->create());
    $payload = ['source' => 'studio', 'name' => 'New', 'settings' => $settings];

    $this->post(route('admin.themes.store'), $payload)->assertSessionHasErrors($error);
    $this->post(route('admin.themes.draft.store'), $payload)->assertSessionHasErrors($error);
    $preview = $this->postJson(route('admin.themes.draft.preview'), $payload)->assertJsonValidationErrors($error);

    expect($preview->getContent())->not->toContain('evil.test')
        ->and(CustomTheme::query()->count())->toBe(0)
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull();
})->with([
    'colour name' => [['primary' => 'red'], 'settings.primary'],
    'four digits' => [['background' => '#1234'], 'settings.background'],
    'css in a colour' => [['text' => '#fff; } </style><script src=//evil.test>'], 'settings.text'],
    'colour as a list' => [['primary' => ['#b4521e']], 'settings.primary'],
    'unknown font' => [['headingFont' => 'comic-sans'], 'settings.headingFont'],
    'font as a list' => [['bodyFont' => ['inter']], 'settings.bodyFont'],
    'unknown radius' => [['radius' => 'huge'], 'settings.radius'],
    'unknown effect' => [['effect' => 'fire'], 'settings.effect'],
    'unknown layout' => [['layout' => 'magazine'], 'settings.layout'],
    'unknown setting' => [['shadow' => 'large'], 'settings'],
]);

test('a theme needs a name and an existing source', function (array $payload, string $error) {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => [], ...$payload])
        ->assertSessionHasErrors($error);

    expect(CustomTheme::query()->count())->toBe(0);
})->with([
    'blank name' => [['name' => '   '], 'name'],
    'long name' => [['name' => str_repeat('ą', 81)], 'name'],
    'control character' => [['name' => "Bak\u{0007}ery"], 'name'],
    'unknown source' => [['source' => 'custom-aaaaaaaa'], 'source'],
    'no source' => [['source' => null], 'source'],
]);

test('two themes may share a name', function () {
    CustomTheme::factory()->create(['name' => 'Bakery']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'Bakery', 'settings' => []])
        ->assertSessionHasNoErrors();

    expect(CustomTheme::query()->where('name', 'Bakery')->count())->toBe(2);
});

test('a taken slug is drawn again', function () {
    CustomTheme::factory()->create()->forceFill(['slug' => 'custom-aaaaaaaa'])->save();
    $admin = User::factory()->admin()->create();
    Str::createRandomStringsUsingSequence(['aaaaaaaa', 'bbbbbbbb']);

    try {
        $theme = app(SaveCustomTheme::class)->create($admin, 'studio', 'New', []);
    } finally {
        Str::createRandomStringsNormally();
    }

    expect($theme->slug)->toBe('custom-bbbbbbbb');
});

test('a stale form is rejected', function (array $change) {
    $theme = CustomTheme::factory()->create([
        'name' => 'Bakery',
        'settings' => ['primary' => '#b4521e'],
        'overrides' => ['light' => ['--accent' => '#ffe7d6'], 'dark' => []],
        'custom_css' => '.hero { letter-spacing: 1px }',
    ]);
    $stale = themeForm($theme, ['name' => 'Mine']);
    $theme->update($change);
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(User::factory()->admin()->create());

    $this->put(route('admin.themes.update', $theme), $stale)->assertSessionHasErrors('conflict');
    expect($theme->refresh()->getAttributes())->toBe($before);

    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['name' => 'Mine']))->assertSessionHasNoErrors();
    expect($theme->refresh()->name)->toBe('Mine');
})->with([
    'name' => [['name' => 'Cafe']],
    'setting' => [['settings' => ['primary' => '#1e52b4']]],
    'override' => [['overrides' => ['light' => ['--accent' => '#ffd6e7'], 'dark' => []]]],
    'custom css' => [['custom_css' => '.hero { letter-spacing: 2px }']],
]);

test('the version of a form cannot be computed without the key of the application', function () {
    $theme = CustomTheme::factory()->create();
    $version = ThemeFormData::versionOf($theme);

    config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);

    // Otherwise a viewer could test a guess about the hidden fields.
    expect(ThemeFormData::versionOf($theme))->not->toBe($version);
});

test('saving a theme drops a setting that no longer exists', function () {
    $theme = CustomTheme::factory()->create(['settings' => ['primary' => '#b4521e', 'shadow' => 'large']]);
    expect(app(ThemeCatalogue::class)->all())->not->toHaveKey($theme->slug);

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => ['primary' => '#b4521e']]))
        ->assertSessionHasNoErrors();

    expect($theme->refresh()->settings)->toBe(['primary' => '#b4521e'])
        ->and(app(ThemeCatalogue::class)->all())->toHaveKey($theme->slug)
        ->and(AuditLog::query()->where('action', AuditAction::ThemeUpdated)->count())->toBe(1);
});

test('saving a theme without changes leaves no trace', function () {
    $theme = CustomTheme::factory()->create(['settings' => ['primary' => '#b4521e', 'radius' => 'none']]);
    $before = $theme->refresh()->getAttributes();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => ['radius' => 'none', 'primary' => '#b4521e']]))
        ->assertSessionHasNoErrors();

    expect($theme->refresh()->getAttributes())->toBe($before)->and(AuditLog::query()->count())->toBe(0);
});

test('the live preview returns the styles of the draft and stores nothing', function () {
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['settings' => ['primary' => '#1e52b4']]);
    $before = $theme->refresh()->getAttributes();
    $this->actingAs(User::factory()->admin()->create());

    $edited = $this->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => ['primary' => '#b4521e']])
        ->assertOk()->assertExactJsonStructure(['css', 'failures'])->json();
    $new = $this->postJson(route('admin.themes.draft.preview'), ['source' => 'studio', 'settings' => UNREADABLE])->assertOk()->json();

    // Samples of both modes only: no rule may reach the panel itself.
    foreach ([$theme->slug => $edited['css'], CustomTheme::DRAFT_SLUG => $new['css']] as $slug => $css) {
        $selectors = array_map(fn (string $rule): string => Str::before($rule, ' {'), explode("\n", $css));
        expect($selectors)->toBe([
            "[data-appearance-preview][data-theme='{$slug}'][data-mode='light']",
            "[data-appearance-preview][data-theme='{$slug}'][data-mode='dark']",
        ]);
    }

    $theme->settings = ['primary' => '#b4521e'];
    expect($edited['css'])->toContain('--primary: '.app(ThemeCatalogue::class)->make($theme)->tokens()['light']['--primary'].';')
        ->and($edited['failures'])->toBe([])
        ->and($new['failures'][0])->toHaveKeys(['mode', 'front', 'back', 'ratio', 'minimum'])
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull()
        ->and($theme->refresh()->getAttributes())->toBe($before)
        ->and(CustomTheme::query()->count())->toBe(1);
});

test('the live preview is limited and leaves the page cache alone', function () {
    config(['responsecache.enabled' => true, 'cache.stores.responses' => ['driver' => 'array', 'serialize' => false]]);
    $this->actingAs(User::factory()->admin()->create());
    Cache::store('responses')->put('stored-page', 'html');
    $payload = ['source' => 'studio', 'settings' => READABLE];

    $this->postJson(route('admin.themes.draft.preview'), $payload)->assertOk()->assertHeader('X-RateLimit-Limit', 120);
    $this->post(route('admin.themes.draft.store'), $payload)->assertSessionHasNoErrors();

    expect(Cache::store('responses')->has('stored-page'))->toBeTrue();
});

test('a draft is visible only in the session of its author', function () {
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $published = primaryOf($theme->slug);
    $author = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();

    $this->actingAs($author)->withHeader('X-Inertia', 'true')
        ->post(route('admin.themes.draft.store'), themeDraft($theme, ['name' => 'Draft', 'settings' => ['primary' => '#b4521e']]))
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('home'));
    $this->flushHeaders();

    $draft = $this->actingAs($author)->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('theme', [
            'slug' => $theme->slug, 'effect' => 'bubbles', 'preview' => true, 'editUrl' => route('admin.themes.edit', $theme),
        ]));
    expect(documentPrimary($draft))->not->toBe($published)
        ->and($theme->refresh()->settings)->toBe(['primary' => '#1e52b4']);

    $this->flushSession();
    expect(documentPrimary($this->actingAs($other)->get('/')))->toBe($published);
    auth()->forgetGuards();
    $this->flushSession();
    expect(documentPrimary($this->get('/')))->toBe($published);
});

test('a draft of a new theme shows its name and unreadable colours', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), ['source' => 'ocean', 'name' => 'Bakery', 'settings' => UNREADABLE])
        ->assertSessionHasNoErrors();

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('theme', [
            'slug' => CustomTheme::DRAFT_SLUG, 'effect' => 'bubbles', 'preview' => true,
            'editUrl' => route('admin.themes.create', ['source' => 'ocean']),
        ]));
    $this->get(route('admin.site-settings.edit'))->assertInertia(fn (Assert $page) => $page
        ->where('previewTheme', CustomTheme::DRAFT_SLUG)
        ->where('themes', array_keys(app(ThemeRegistry::class)->all()))
        ->where('themeNames.'.CustomTheme::DRAFT_SLUG, 'Bakery'));
});

test('the editor of a drafted theme gets the draft back', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => ['primary' => '#1e52b4']]);
    $other = CustomTheme::factory()->create();
    $version = ThemeFormData::versionOf($theme->refresh());
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), themeDraft($theme, ['name' => 'Draft', 'settings' => ['primary' => '#b4521e']]))
        ->assertSessionHasNoErrors();

    // Twice: looking at the form does not use the draft up.
    foreach (range(1, 2) as $visit) {
        $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page
            ->where('draft.name', 'Draft')
            ->where('draft.settings.primary', '#b4521e')
            ->where('draft.settings.radius', null)
            ->where('draft.version', $version)
            ->where('theme.name', 'Bakery')
            ->where('theme.settings.primary', '#1e52b4'));
    }

    $this->get(route('admin.themes.edit', $other))->assertInertia(fn (Assert $page) => $page->where('draft', null));
    $this->get(route('admin.themes.create', ['source' => $theme->slug]))->assertInertia(fn (Assert $page) => $page->where('draft', null));

    $this->delete(route('admin.themes.preview.destroy'));
    $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page->where('draft', null));
});

test('the form of a new theme gets the draft of the same source back', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), ['source' => 'ocean', 'settings' => UNREADABLE])
        ->assertSessionHasNoErrors();

    $this->get(route('admin.themes.create', ['source' => 'ocean']))->assertInertia(fn (Assert $page) => $page
        ->where('draft.name', null)
        ->where('draft.settings.text', UNREADABLE['text'])
        ->where('draft.version', null)
        ->where('source.settings.text', null));
    $this->get(route('admin.themes.create', ['source' => 'purple']))->assertInertia(fn (Assert $page) => $page->where('draft', null));
});

test('a draft stays with its session and with the right to change themes', function () {
    $theme = CustomTheme::factory()->create();
    $author = themeAccount([Permission::SiteSettingsView, Permission::SiteSettingsUpdate]);
    $this->actingAs($author)->post(route('admin.themes.draft.store'), themeDraft($theme));
    $draft = session(ThemeResolver::DRAFT_KEY);

    $author->roles()->sole()->revokePermissionTo(Permission::SiteSettingsUpdate->value);
    $this->actingAs($author->fresh())->get(route('admin.themes.edit', $theme))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('draft', null));
    expect(session(ThemeResolver::DRAFT_KEY))->toBe($draft);

    $this->flushSession();
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.themes.edit', $theme))
        ->assertInertia(fn (Assert $page) => $page->where('draft', null));
});

test('a draft older than the saved theme ends in a conflict', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => ['primary' => '#1e52b4']]);
    $draft = themeDraft($theme, ['settings' => ['primary' => '#b4521e']]);
    // Someone saves between opening the form and trying the draft.
    $theme->update(['name' => 'Cafe']);
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), $draft)->assertSessionHasNoErrors();

    $props = $this->get(route('admin.themes.edit', $theme))->assertOk()->viewData('page')['props'];
    expect($props['draft']['settings']['primary'])->toBe('#b4521e')
        ->and($props['draft']['version'])->toBe($draft['version'])->not->toBe($props['theme']['version']);

    $this->put(route('admin.themes.update', $theme), $props['draft'])->assertSessionHasErrors('conflict');
    expect($theme->refresh())->name->toBe('Cafe')->settings->toBe(['primary' => '#1e52b4']);
});

test('a conflict ends the draft of that theme only', function () {
    [$theme, $other] = CustomTheme::factory()->count(2)->create();
    $stale = themeForm($theme);
    $theme->update(['name' => 'Cafe']);
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), themeDraft($other))->assertSessionHasNoErrors();

    $this->put(route('admin.themes.update', $theme), $stale)->assertSessionHasErrors('conflict');
    $this->get(route('admin.themes.edit', $other))->assertInertia(fn (Assert $page) => $page->has('draft.settings'));

    $this->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, ...$stale])->assertSessionHasNoErrors();
    $this->put(route('admin.themes.update', $theme), $stale)->assertSessionHasErrors('conflict');

    // A reload would otherwise bring the old version back, and with it the conflict.
    $this->get(route('admin.themes.edit', $theme))->assertInertia(fn (Assert $page) => $page
        ->where('draft', null)
        ->where('theme.name', 'Cafe'));
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('theme.preview', false));
});

test('a draft of a stored theme names the version it is based on', function () {
    $theme = CustomTheme::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, 'settings' => []])
        ->assertSessionHasErrors('version');

    expect(session()->has(ThemeResolver::DRAFT_KEY))->toBeFalse();
});

test('the preview of a finished theme has no way back to a form', function () {
    $this->actingAs(User::factory()->admin()->create())->post(route('admin.themes.preview.store'), ['theme' => 'ocean']);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('theme.preview', true)->where('theme.editUrl', null));
});

test('a previewed page stays out of the shared page cache', function () {
    config(['responsecache.enabled' => true, 'responsecache.debug.enabled' => true, 'cache.stores.responses' => ['driver' => 'array', 'serialize' => false]]);
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $published = primaryOf($theme->slug);
    $admin = User::factory()->admin()->create();
    $become = function (?User $user): void {
        auth()->forgetGuards();
        $this->flushSession();
        $user === null ?: $this->actingAs($user);
    };

    $become($admin);
    $this->post(route('admin.themes.draft.store'), themeDraft($theme, ['settings' => ['primary' => '#b4521e']]));
    $draft = session(ThemeResolver::DRAFT_KEY);
    $editUrl = trim((string) json_encode(route('admin.themes.edit', $theme)), '"');
    $previewed = $this->get('/')->assertOk()->assertHeaderMissing('ETag');
    expect(documentPrimary($previewed))->not->toBe($published)
        ->and($previewed->headers->getCacheControlDirective('public'))->toBeNull()
        ->and($previewed->getContent())->toContain($editUrl);

    // The first guest does not get the draft; the second is served from the cache.
    $become(null);
    expect(documentPrimary($this->get('/')))->toBe($published);
    $cached = $this->get('/');
    expect($cached->headers->get('X-Cache-Status'))->toBe('HIT')
        ->and(documentPrimary($cached))->toBe($published)
        ->and($cached->getContent())->not->toContain($editUrl);

    // Nor does the stored page hide the draft from its author.
    $become($admin);
    expect(documentPrimary($this->withSession([ThemeResolver::DRAFT_KEY => $draft])->get('/')))->toBe(documentPrimary($previewed));
});

test('one preview at a time, ended by one button', function () {
    $this->actingAs(User::factory()->admin()->create());
    $draft = ['source' => 'studio', 'name' => 'New', 'settings' => READABLE];

    $this->post(route('admin.themes.preview.store'), ['theme' => 'purple']);
    $this->post(route('admin.themes.draft.store'), $draft);
    expect(session()->has(ThemeResolver::DRAFT_KEY))->toBeTrue()->and(session()->has(ThemeResolver::PREVIEW_KEY))->toBeFalse();

    $this->post(route('admin.themes.preview.store'), ['theme' => 'purple']);
    expect(session()->has(ThemeResolver::DRAFT_KEY))->toBeFalse()->and(session(ThemeResolver::PREVIEW_KEY))->toBe('purple');

    $this->post(route('admin.themes.draft.store'), $draft);
    $this->delete(route('admin.themes.preview.destroy'));
    expect(session()->has(ThemeResolver::DRAFT_KEY))->toBeFalse()->and(session()->has(ThemeResolver::PREVIEW_KEY))->toBeFalse();
});

test('saving a theme ends the draft of this session', function () {
    $this->actingAs(User::factory()->admin()->create());
    $draft = ['source' => 'studio', 'name' => 'New', 'settings' => READABLE];

    $this->post(route('admin.themes.draft.store'), $draft);
    $this->post(route('admin.themes.store'), $draft)->assertSessionHasNoErrors();

    expect(session()->has(ThemeResolver::DRAFT_KEY))->toBeFalse();
});

test('a draft ends when its author loses the right to change themes', function () {
    $user = themeAccount([Permission::SiteSettingsView, Permission::SiteSettingsUpdate]);
    $this->actingAs($user)->post(route('admin.themes.draft.store'), ['source' => 'ocean', 'settings' => []]);
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('theme.preview', true));

    $user->roles()->sole()->revokePermissionTo(Permission::SiteSettingsUpdate->value);

    $this->actingAs($user->fresh())->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('theme.preview', false)->where('theme.slug', 'studio'));
});

test('an unreadable draft is ignored', function (mixed $draft) {
    Exceptions::fake();

    $this->actingAs(User::factory()->admin()->create())->withSession([ThemeResolver::DRAFT_KEY => $draft])
        ->get('/')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('theme.preview', false)->where('theme.slug', 'studio'));
    Exceptions::assertNothingReported();
})->with([
    'text' => ['purple'],
    'empty' => [[]],
    'deleted theme' => [['theme_id' => 999, 'source' => null, 'name' => null, 'settings' => [], 'version' => 'v1']],
    'removed source' => [['theme_id' => null, 'source' => 'removed', 'name' => null, 'settings' => []]],
    'unknown setting' => [['theme_id' => null, 'source' => 'studio', 'name' => null, 'settings' => ['shadow' => 'large']]],
    'css as a colour' => [['theme_id' => null, 'source' => 'studio', 'name' => null, 'settings' => ['primary' => 'red; }']]],
    'wrong types' => [['theme_id' => [], 'source' => 5, 'name' => 5, 'settings' => 'none']],
]);

test('the active theme cannot be deleted', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery']);
    publishTheme($theme->slug);
    $this->actingAs(User::factory()->admin()->create());

    $this->delete(route('admin.themes.destroy', $theme))->assertSessionHasErrors('theme');
    expect(CustomTheme::query()->count())->toBe(1)->and(AuditLog::query()->count())->toBe(0);

    publishTheme('studio');
    $this->delete(route('admin.themes.destroy', $theme))
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.themes.index'));
    expect(CustomTheme::query()->count())->toBe(0);
});

test('a theme activated by the first settings save cannot be deleted', function () {
    $theme = CustomTheme::factory()->create();
    $admin = User::factory()->admin()->create();
    // No settings row to lock yet; it appears while the delete waits for the theme.
    DB::listen(function (QueryExecuted $query) use ($theme): void {
        if (str_contains($query->sql, 'custom_themes') && SiteSetting::query()->doesntExist()) {
            SiteSetting::factory()->create(['theme' => $theme->slug]);
        }
    });

    expect(fn () => app(DeleteCustomTheme::class)->handle($admin, $theme))
        ->toThrow(ValidationException::class, __('admin.themes.deleteActive'));
    expect(CustomTheme::query()->count())->toBe(1);
});

test('a theme deleted while it was being chosen is not activated', function () {
    $theme = CustomTheme::factory()->create();
    SiteSetting::factory()->create(['theme' => 'studio']);
    $admin = User::factory()->admin()->create();
    // The request accepted the theme; it is gone before the settings are locked.
    $this->app->beforeResolving(UpdateSiteSettings::class, function () use ($theme): void {
        CustomTheme::query()->whereKey($theme->id)->delete();
    });

    $this->actingAs($admin)->put(route('admin.site-settings.update'), [
        'updated_at' => SiteSetting::query()->sole()->updated_at->toIso8601String(),
        'site_name' => 'Bakery',
        'default_theme' => 'system',
        'contact_auto_reply' => false,
        'announcement_enabled' => false,
        'announcement_tone' => 'info',
        'translations' => ['en' => ['tagline' => ''], 'pl' => ['tagline' => ''], 'de' => ['tagline' => '']],
        'theme' => $theme->slug,
    ])->assertSessionHasErrors(['theme' => __('admin.themes.chosenDeleted')]);

    expect(SiteSetting::query()->value('theme'))->toBe('studio');
});

test('saving the active theme publishes it at once', function () {
    config(['responsecache.enabled' => true, 'cache.stores.responses' => ['driver' => 'array', 'serialize' => false]]);
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $before = $this->get('/');

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => ['primary' => '#b4521e']]))
        ->assertSessionHasNoErrors();
    auth()->forgetGuards();
    $this->flushSession();
    $after = $this->get('/');

    expect(documentPrimary($after))->toBe(primaryOf($theme->slug))->not->toBe(documentPrimary($before))
        ->and($after->viewData('page')['version'])->not->toBe($before->viewData('page')['version']);
});

test('editors get 403', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery']);
    $this->actingAs(User::factory()->editor()->create());

    $this->get(route('admin.themes.index'))->assertForbidden();
    $this->get(route('admin.themes.create'))->assertForbidden();
    $this->get(route('admin.themes.edit', $theme))->assertForbidden();
    $this->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => []])->assertForbidden();
    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['name' => 'Changed']))->assertForbidden();
    $this->delete(route('admin.themes.destroy', $theme))->assertForbidden();
    $this->postJson(route('admin.themes.draft.preview'), ['source' => 'studio', 'settings' => []])->assertForbidden();
    $this->post(route('admin.themes.draft.store'), ['source' => 'studio', 'settings' => []])->assertForbidden();

    expect(CustomTheme::query()->pluck('name')->all())->toBe(['Bakery'])
        ->and(session(ThemeResolver::DRAFT_KEY))->toBeNull();
});

test('who only views the settings opens the themes read-only', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => ['primary' => '#b4521e']]);
    $this->actingAs(themeAccount([Permission::SiteSettingsView]));

    $this->get(route('admin.themes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('can.create', false)
        ->where('items', fn ($items): bool => $items->every(fn (array $item): bool => ! in_array(true, $item['can'], true))));
    $this->get(route('admin.themes.edit', $theme))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('theme.settings.primary', '#b4521e')
        ->where('can', ['update' => false, 'delete' => false, 'copy' => false]));
    $this->get(route('admin.themes.create'))->assertForbidden();
    $this->post(route('admin.themes.draft.store'), ['theme_id' => $theme->id, 'settings' => []])->assertForbidden();
});

test('the list has the themes of the code and the stored ones, broken included', function () {
    Exceptions::fake();
    $active = CustomTheme::factory()->basedOn('ocean')->create(['name' => 'Bakery']);
    $broken = CustomTheme::factory()->basedOn('removed')->create(['name' => 'Old']);
    publishTheme($active->slug);

    $items = $this->actingAs(User::factory()->admin()->create())->get(route('admin.themes.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/themes/index', true))
        ->inertiaProps('items');

    expect(array_column($items, 'slug'))->toBe([...array_keys(app(ThemeRegistry::class)->all()), $active->slug, $broken->slug]);
    $items = array_column($items, null, 'slug');
    expect($items['ocean'])->id->toBeNull()->isActive->toBeFalse()->can->toBe(['update' => false, 'delete' => false, 'copy' => true])
        ->and($items[$active->slug])->toMatchArray([
            'id' => $active->id, 'name' => 'Bakery', 'baseName' => __('admin.themes.ocean.name'), 'effect' => 'bubbles',
            'isActive' => true, 'isWorking' => true, 'can' => ['update' => true, 'delete' => false, 'copy' => true],
        ])
        ->and($items[$broken->slug])->toMatchArray([
            'baseName' => null, 'isActive' => false, 'isWorking' => false, 'can' => ['update' => true, 'delete' => true, 'copy' => false],
        ]);
});

test('the editor gets the settings, the look of the base and the choices', function () {
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['name' => 'Bakery', 'settings' => ['primary' => '#b4521e', 'bodyFont' => 'manrope']]);
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.themes.edit', $theme))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/themes/edit', true)
        ->where('theme.settings', [
            'primary' => '#b4521e', 'background' => null, 'text' => null,
            'layout' => null, 'headingFont' => null, 'bodyFont' => 'manrope', 'radius' => null, 'effect' => null,
        ])
        ->where('theme.version', ThemeFormData::versionOf($theme->refresh()))
        ->where('base.slug', 'ocean')
        ->where('base.effect', 'bubbles')
        ->where('base.layout', 'default')
        ->where('base.colors.primary', fn (string $color): bool => preg_match('/^#[0-9a-f]{6}$/', $color) === 1)
        ->where('source', null)
        ->where('previewSlug', $theme->slug)
        ->has('options.fonts', 6)
        ->where('options.radii', ['none', 'small', 'medium', 'large'])
        ->where('options.effects.0', 'none')
        ->where('options.layouts', [
            ['value' => 'clinic', 'setsHeadingFont' => false, 'setsBodyFont' => false, 'setsRadius' => true],
            ['value' => 'editorial', 'setsHeadingFont' => true, 'setsBodyFont' => false, 'setsRadius' => true],
            ['value' => 'industrial', 'setsHeadingFont' => true, 'setsBodyFont' => true, 'setsRadius' => true],
            ['value' => 'professional', 'setsHeadingFont' => true, 'setsBodyFont' => false, 'setsRadius' => true],
        ]));

    $this->get(route('admin.themes.create', ['source' => $theme->slug]))->assertInertia(fn (Assert $page) => $page
        ->component('admin/themes/create', true)
        ->where('theme', null)
        ->where('source.slug', $theme->slug)
        ->where('source.name', 'Bakery')
        ->where('source.settings.primary', '#b4521e')
        ->where('base.slug', 'ocean')
        ->where('previewSlug', CustomTheme::DRAFT_SLUG));

    // Without a usable source the form starts from the theme visitors see.
    foreach ([[], ['source' => 'removed'], ['source' => ['x']]] as $query) {
        $this->get(route('admin.themes.create', $query))->assertInertia(fn (Assert $page) => $page->where('source.slug', 'studio'));
    }
});

test('a theme whose base is gone opens and can be deleted, but not saved', function () {
    Exceptions::fake();
    $theme = CustomTheme::factory()->basedOn('removed')->create();
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('admin.themes.edit', $theme))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('base', null)->where('can.copy', false));
    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['name' => 'Changed']))->assertSessionHasErrors('theme');
    $this->postJson(route('admin.themes.draft.preview'), ['theme_id' => $theme->id, 'settings' => []])->assertJsonValidationErrors('theme');
    $this->delete(route('admin.themes.destroy', $theme))->assertSessionHasNoErrors();

    expect(CustomTheme::query()->count())->toBe(0);
});

test('the audit log names the changed settings, never the custom css', function () {
    $admin = User::factory()->admin()->create();
    $source = CustomTheme::factory()->create(['custom_css' => '.secret-rule { color: red }']);
    $this->actingAs($admin);

    $this->post(route('admin.themes.store'), ['source' => $source->slug, 'name' => 'Bakery', 'settings' => ['primary' => '#b4521e']]);
    $theme = CustomTheme::query()->where('name', 'Bakery')->sole();
    $this->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => ['radius' => 'none']]));
    // Nothing changed: no entry.
    $this->put(route('admin.themes.update', $theme), themeForm($theme))->assertSessionHasNoErrors();
    // The copy keeps the css of its source, so deleting it needs the reserved permission.
    $admin->givePermissionTo(Permission::ThemesAdvanced->value);
    $this->delete(route('admin.themes.destroy', $theme));

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('action')->all())->toBe([AuditAction::ThemeCreated, AuditAction::ThemeUpdated, AuditAction::ThemeDeleted])
        ->and($entries->pluck('subject_id')->unique()->all())->toBe([$theme->id])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$admin->id])
        ->and($entries[0]->changes)->toEqual(['name' => ['old' => null, 'new' => 'Bakery'], 'primary' => ['old' => null, 'new' => '#b4521e']])
        ->and($entries[1]->changes)->toEqual(['primary' => ['old' => '#b4521e', 'new' => null], 'radius' => ['old' => null, 'new' => 'none']])
        ->and($entries[2]->changes['name'])->toEqual(['old' => 'Bakery', 'new' => null])
        ->and($entries->toJson())->not->toContain('secret-rule');
});

/** The answer to an Inertia visit of a document loaded with this asset version. */
function inertiaVisit(string $url, string $version): TestResponse
{
    return test()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->get($url);
}

function documentVersion(string $url): string
{
    return test()->get($url)->assertOk()->viewData('page')['version'];
}

test('a refused save of the active theme comes back without a reload', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $this->actingAs(User::factory()->admin()->create());
    $edit = route('admin.themes.edit', $theme);
    $version = documentVersion($edit);
    $stale = themeForm($theme, ['name' => 'Mine']);

    // Someone else changes the colours visitors see.
    $theme->update(['settings' => ['primary' => '#b4521e']]);
    app(SiteSettingsRepository::class)->forget();

    $this->from($edit)->put(route('admin.themes.update', $theme), $stale)->assertRedirect($edit);
    // A 409 would reload the page and drop the changes the form holds.
    inertiaVisit($edit, $version)->assertOk()->assertJsonStructure(['props' => ['errors' => ['conflict']]]);
});

test('a refusal that ends a draft comes back without a reload', function () {
    $theme = CustomTheme::factory()->create(['name' => 'Bakery', 'settings' => ['primary' => '#1e52b4']]);
    $draft = themeDraft($theme, ['settings' => ['primary' => '#b4521e']]);
    $theme->update(['name' => 'Cafe']);
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.draft.store'), $draft)->assertSessionHasNoErrors();
    $edit = route('admin.themes.edit', $theme);
    $version = documentVersion($edit);

    $this->from($edit)->put(route('admin.themes.update', $theme), $draft)->assertRedirect($edit);
    inertiaVisit($edit, $version)->assertOk()->assertJsonStructure(['props' => ['errors' => ['conflict']]]);
});

test('the answer to a save of the active theme keeps its flash data', function (array $settings, string $flash) {
    $theme = CustomTheme::factory()->create(['settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $this->actingAs(User::factory()->admin()->create());
    $edit = route('admin.themes.edit', $theme);
    $version = documentVersion($edit);
    // Seen on the site before the save; Back shows the document of before.
    $this->post(route('admin.themes.draft.store'), themeDraft($theme, ['settings' => ['primary' => '#7a1eb4']]))->assertSessionHasNoErrors();

    $this->from($edit)->put(route('admin.themes.update', $theme), themeForm($theme, ['settings' => $settings]))->assertRedirect($edit);

    expect(inertiaVisit($edit, $version)->assertOk()->json('flash'))->toHaveKey($flash);
})->with([
    'saved' => [['primary' => '#b4521e'], 'toast'],
    'unreadable' => [UNREADABLE, 'contrastFailures'],
]);

test('the site and the way to it reload after a change of the theme', function () {
    $theme = CustomTheme::factory()->create(['settings' => ['primary' => '#1e52b4']]);
    publishTheme($theme->slug);
    $this->actingAs(User::factory()->admin()->create());
    $site = documentVersion(route('home'));
    $panel = documentVersion(route('admin.themes.index'));

    inertiaVisit(route('home'), $site)->assertOk();
    // The panel does not load the look of the site, so the way there is a full load.
    inertiaVisit(route('home'), $panel)->assertStatus(409)->assertHeader('X-Inertia-Location', route('home'));

    $this->flushHeaders();
    $theme->update(['settings' => ['primary' => '#b4521e']]);
    app(SiteSettingsRepository::class)->forget();

    inertiaVisit(route('home'), $site)->assertStatus(409);
    // The account pages wear the theme too.
    inertiaVisit(route('profile.edit'), $site)->assertStatus(409);
    inertiaVisit(route('admin.themes.index'), $panel)->assertOk();
});
