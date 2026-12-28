<?php

use App\Enums\VisualDirection;
use App\Models\CustomTheme;
use App\Models\SiteSetting;
use App\Models\User;
use App\Themes\Theme;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeValidator;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * Register one extra theme with the given composition and make it the
 * theme of the installation. Not every composition has a built-in theme,
 * so the tests bring their own.
 */
function useThemeWithDirection(VisualDirection $direction): void
{
    $theme = new class($direction) extends Theme
    {
        public function __construct(private readonly VisualDirection $direction) {}

        public function slug(): string
        {
            return 'test-direction';
        }

        public function tokens(): array
        {
            return ['light' => [], 'dark' => []];
        }

        public function layout(): VisualDirection
        {
            return $this->direction;
        }
    };

    app()->instance(ThemeRegistry::class, new class(app(ThemeValidator::class), $theme) extends ThemeRegistry
    {
        public function __construct(ThemeValidator $validator, private readonly Theme $extra)
        {
            parent::__construct($validator);
        }

        public function all(): array
        {
            return [...parent::all(), $this->extra->slug() => $this->extra];
        }
    });

    config(['app.theme' => 'test-direction']);
}

test('a public page carries the composition of its theme', function (VisualDirection $direction) {
    useThemeWithDirection($direction);

    $response = $this->get('/');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('direction', $direction->value));
    expect($response->getContent())
        ->toContain('data-theme="test-direction"')
        ->toContain('data-direction="'.$direction->value.'"');
})->with([
    'clinic' => [VisualDirection::Clinic],
    'editorial' => [VisualDirection::Editorial],
    'industrial' => [VisualDirection::Industrial],
    'professional' => [VisualDirection::Professional],
]);

test('the default composition renders no attribute', function () {
    useThemeWithDirection(VisualDirection::Default);

    expect($this->get('/')->getContent())
        ->toContain('data-theme="test-direction"')
        ->not->toContain('data-direction=');
});

test('the admin panel never carries the composition of the public theme', function (VisualDirection $direction) {
    useThemeWithDirection($direction);

    $html = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.index'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-surface="admin"')
        ->not->toContain('data-direction=');
})->with([
    'clinic' => [VisualDirection::Clinic],
    'editorial' => [VisualDirection::Editorial],
    'industrial' => [VisualDirection::Industrial],
    'professional' => [VisualDirection::Professional],
]);

test('the standard layout replaces the one of the base theme', function () {
    useThemeWithDirection(VisualDirection::Editorial);
    $copy = fn (array $settings): string => CustomTheme::factory()->basedOn('test-direction')->create(['settings' => $settings])->slug;
    SiteSetting::factory()->create(['theme' => $copy(['layout' => 'default'])]);

    expect($this->get('/')->assertOk()->getContent())
        ->not->toContain('data-direction=')
        ->and(app(ThemeCatalogue::class)->find($copy([]))?->layout())->toBe(VisualDirection::Editorial);
});
