<?php

use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Themes\Theme;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeResolver;
use App\Themes\ThemeValidator;
use Inertia\Testing\AssertableInertia as Assert;

test('without a choice APP_THEME applies, and studio when it names nothing', function () {
    expect($this->get('/')->getContent())->toContain('data-theme="studio"');

    config(['app.theme' => 'ocean']);
    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page
            ->where('theme', ['slug' => 'ocean', 'effect' => 'bubbles', 'preview' => false, 'editUrl' => null]));
    expect($this->get('/')->getContent())
        ->toContain('data-theme="ocean"')
        ->toContain("html[data-theme='ocean']:where(:not([data-surface='admin']))");

    config(['app.theme' => 'unknown']);
    expect($this->get('/')->getContent())->toContain('data-theme="studio"');
});

test('the saved theme wins over APP_THEME', function () {
    config(['app.theme' => 'ocean']);
    SiteSetting::factory()->create(['theme' => 'holiday']);

    expect($this->get('/')->getContent())->toContain('data-theme="holiday"');
});

test('a saved theme whose files are gone falls back like an unset one', function () {
    config(['app.theme' => 'ocean']);
    SiteSetting::factory()->create(['theme' => 'removed-demo-theme']);

    expect($this->get('/')->getContent())->toContain('data-theme="ocean"');

    config(['app.theme' => 'studio']);
    expect($this->get('/')->getContent())->toContain('data-theme="studio"');
});

test('a preview is seen only by the administrator who started it', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->withHeader('X-Inertia', 'true')
        ->post(route('admin.themes.preview.store'), ['theme' => 'purple'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('home'));
    expect(session(ThemeResolver::PREVIEW_KEY))->toBe('purple');
    $this->flushHeaders();

    expect($this->actingAs($admin)->get('/')->getContent())->toContain('data-theme="purple"');
    expect(SiteSetting::query()->value('theme'))->toBeNull();

    $this->actingAs($admin)->delete(route('admin.themes.preview.destroy'))
        ->assertRedirect(route('admin.site-settings.edit'));
    expect($this->actingAs($admin)->get('/')->getContent())->toContain('data-theme="studio"');
});

test('a preview left in the session of someone without the right is ignored', function () {
    $html = $this->withSession([ThemeResolver::PREVIEW_KEY => 'purple'])->get('/')->getContent();

    expect($html)->toContain('data-theme="studio"');
});

test('only who may change the site settings previews a theme', function (?string $role) {
    if ($role !== null) {
        $this->actingAs(User::factory()->{$role}()->create());
    }

    $this->post(route('admin.themes.preview.store'), ['theme' => 'ocean'])
        ->assertStatus($role === null ? 302 : 403);

    expect(session(ThemeResolver::PREVIEW_KEY))->toBeNull();
})->with(['guest' => null, 'editor' => 'editor']);

test('an unknown theme cannot be previewed', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.themes.preview.store'), ['theme' => 'neon'])
        ->assertSessionHasErrors('theme');
});

test('changing the theme changes the asset version, so open tabs reload', function () {
    $before = $this->get('/')->viewData('page')['version'];
    SiteSetting::factory()->create(['theme' => 'ocean']);
    app(SiteSettingsRepository::class)->forget();

    expect($this->get('/')->viewData('page')['version'])->not->toBe($before);
});

test('the sample stylesheet declares every theme in both modes', function () {
    $css = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.themes.styles'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
        ->getContent();

    foreach (array_keys(app(ThemeRegistry::class)->all()) as $slug) {
        expect($css)->toContain("[data-theme='{$slug}'][data-mode='light']")
            ->toContain("[data-theme='{$slug}'][data-mode='dark']");
    }
});

test('a theme value that could leave its CSS block is rejected', function (string $value) {
    $theme = new class($value) extends Theme
    {
        public function __construct(private readonly string $value) {}

        public function slug(): string
        {
            return 'broken';
        }

        public function tokens(): array
        {
            return ['light' => ['--primary' => $this->value], 'dark' => ['--primary' => $this->value]];
        }
    };

    expect(fn () => app(ThemeValidator::class)->validate($theme))->toThrow(InvalidArgumentException::class);
})->with(['red; } body { display: none', 'url(https://example.com/x.png)', '</style><script>']);
