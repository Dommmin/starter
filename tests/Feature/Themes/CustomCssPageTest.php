<?php

use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\CustomTheme;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\SiteSetting;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Themes\CustomCssPages;
use App\Themes\ThemeResolver;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Characters that escaping would change are part of it. */
const SITE_CSS = "main > h1::before { content: \"&\"; }\n@media (width >= 600px) { [data-slot='card'] { letter-spacing: 2px } }";

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'inertia.ssr.enabled' => false]);
});

/** The site wears a theme with this CSS. */
function siteWithCss(?string $css = SITE_CSS): CustomTheme
{
    $theme = CustomTheme::factory()->basedOn('ocean')->create(['custom_css' => $css]);
    SiteSetting::factory()->create(['theme' => $theme->slug]);
    app(SiteSettingsRepository::class)->forget();

    return $theme;
}

/**
 * The element of the custom CSS in a document.
 *
 * @return array{nonce: string, media: string, css: string}|null
 */
function customCssElement(TestResponse $response): ?array
{
    preg_match('#<style id="theme-custom-css" nonce="([^"]*)" media="([^"]*)">(.*?)</style>#s', (string) $response->getContent(), $parts);

    if ($parts === []) {
        expect($response->getContent())->not->toContain('theme-custom-css');

        return null;
    }

    return ['nonce' => $parts[1], 'media' => $parts[2], 'css' => trim($parts[3])];
}

/**
 * What the page cache holds.
 *
 * @return array<string, mixed>
 */
function storedResponses(): array
{
    return Cache::store('responses')->getStore()->all();
}

/** The server prints the media that the client sets for the same page. */
function expectCustomCss(TestResponse $response, bool $applies): void
{
    expect(customCssElement($response)['media'] ?? null)->toBe($applies ? 'all' : 'not all')
        ->and($response->viewData('page')['props']['appliesCustomCss'])->toBe($applies);
}

/**
 * A request for every page of pages/auth and pages/settings, by component.
 *
 * @return array<string, array{0: Closure(): string, 1?: string}>
 */
function pagesWithoutCustomCss(): array
{
    return [
        'auth/login' => [fn (): string => route('login')],
        'auth/register' => [fn (): string => route('register')],
        'auth/forgot-password' => [fn (): string => route('password.request')],
        'auth/reset-password' => [fn (): string => route('password.reset', 'token')],
        'auth/two-factor-challenge' => [fn (): string => route('two-factor.login'), 'challenged'],
        'auth/verify-email' => [fn (): string => route('verification.notice'), 'unverified'],
        'auth/confirm-password' => [fn (): string => route('password.confirm'), 'user'],
        'settings/profile' => [fn (): string => route('profile.edit'), 'user'],
        'settings/security' => [fn (): string => route('security.edit'), 'user'],
        'settings/appearance' => [fn (): string => route('appearance.edit'), 'user'],
        'settings/api-tokens' => [fn (): string => route('api-tokens.index'), 'author'],
    ];
}

test('custom css is printed with the nonce on public pages', function () {
    siteWithCss();

    $response = $this->get('/')->assertOk();
    $element = customCssElement($response);
    $policy = $response->headers->get('Content-Security-Policy') ?? $response->headers->get('Content-Security-Policy-Report-Only');
    $html = (string) $response->getContent();

    expect($element['css'])->toBe(SITE_CSS)
        ->and($element['nonce'])->not->toBe('')
        ->and($policy)->toContain("'nonce-{$element['nonce']}'")
        ->not->toContain('unsafe-inline')
        // After the tokens of the theme, so it wins at the same specificity.
        ->and(strpos($html, 'id="theme-custom-css"'))->toBeGreaterThan(strrpos($html, "html[data-theme='ocean']"));
    expectCustomCss($response, true);
});

test('a theme without custom css prints no element', function (?string $css) {
    siteWithCss($css);

    expect(customCssElement($this->get('/')->assertOk()))->toBeNull();
})->with(['null' => null, 'empty' => '']);

test('custom css is off on sign-in and account pages', function (string $component, Closure $url, string $visitor = 'guest') {
    config(['modules.article_api' => true]);
    siteWithCss();
    $user = User::factory()->admin()->create();

    match ($visitor) {
        'guest' => null,
        'challenged' => $this->withSession(['login.id' => $user->id]),
        'unverified' => $this->actingAs(User::factory()->unverified()->create()),
        default => $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]),
    };

    $response = $this->get($url())->assertOk();

    expect($response->viewData('page')['component'])->toBe($component);
    expectCustomCss($response, false);
})->with(function (): Generator {
    foreach (pagesWithoutCustomCss() as $component => $request) {
        yield $component => [$component, ...$request];
    }
});

test('the test above knows every sign-in and account page', function () {
    $components = collect(['auth', 'settings'])
        ->flatMap(fn (string $area): array => File::allFiles(resource_path("js/pages/{$area}")))
        ->map(fn (SplFileInfo $file): string => $file->getPathname())
        ->filter(fn (string $path): bool => str_ends_with($path, '.tsx') && ! str_ends_with($path, '.test.tsx'))
        ->map(fn (string $path): string => Str::between($path, 'js/pages/', '.tsx'));

    expect($components->sort()->values()->all())->toBe(collect(pagesWithoutCustomCss())->keys()->sort()->values()->all());
});

test('no address for guests only or for signed-in people only gets custom css', function () {
    $paths = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
            && in_array('web', $route->gatherMiddleware(), true)
            && collect($route->gatherMiddleware())->contains(fn (mixed $name): bool => is_string($name) && preg_match('/^(?:auth|guest)(?::|$)/', $name) === 1)
            // Suggestions of names below an article, answered as JSON.
            && ! str_ends_with((string) $route->getName(), 'comments.participants')
            && ! str_starts_with($route->uri(), 'admin'))
        ->map(fn (RoutingRoute $route): string => (string) preg_replace(['/^\{locale\}/', '/\{[^}]+\}/'], ['pl', 'x'], $route->uri()))
        ->unique();
    $pages = app(CustomCssPages::class);

    expect($paths->count())->toBeGreaterThan(10)
        ->and($paths->filter(fn (string $path): bool => $pages->includes(Request::create("/{$path}")))->values()->all())->toBe([]);
});

test('an error page follows the surface it is shown on', function () {
    siteWithCss();
    $this->actingAs(User::factory()->admin()->create());

    expectCustomCss($this->get('/articles/missing')->assertNotFound(), true);
    expectCustomCss($this->get('/pl/missing/deep')->assertNotFound(), true);
    expectCustomCss($this->get('/settings/missing')->assertNotFound(), false);
    expect(customCssElement($this->get('/admin/missing')->assertNotFound()))->toBeNull();
});

test('a refused sign-in keeps custom css off', function () {
    siteWithCss();

    foreach (range(1, 6) as $attempt) {
        $response = $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong']);
    }

    expectCustomCss($response->assertTooManyRequests(), false);
});

test('custom css is switched off in the panel', function () {
    siteWithCss();

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('admin.index'))->assertOk();
    expect(customCssElement($response))->toBeNull()
        ->and($response->viewData('page')['props']['appliesCustomCss'])->toBeFalse()
        ->and($response->getContent())->not->toContain('letter-spacing: 2px');

    // The editor holds it as text for its holder, not as styles.
    expect(customCssElement($this->get(route('admin.themes.index'))->assertOk()))->toBeNull();
    // Refused before the panel starts, but still an address of the panel.
    $this->actingAs(User::factory()->create());
    expect(customCssElement($this->get(route('admin.index'))->assertForbidden()))->toBeNull();
});

test('the previews of a page and an article show it with custom css, and leaving them loads the panel again', function (string $route, string $parameter, Closure $record) {
    siteWithCss();
    $record = $record();
    $this->actingAs(User::factory()->admin()->create());
    $edit = route("admin.{$parameter}s.edit", $record);
    $url = URL::temporarySignedRoute($route, now()->addMinutes(5), [$parameter => $record, 'contentLocale' => 'en']);

    $preview = $this->get($url)->assertOk();
    expectCustomCss($preview, true);
    $panel = $this->get($edit)->assertOk();
    expect(customCssElement($panel))->toBeNull();

    // No visit between the two keeps the document, in either direction.
    foreach ([[$url, $panel], [$edit, $preview]] as [$target, $origin]) {
        $this->get($target, ['X-Inertia' => 'true', 'X-Inertia-Version' => $origin->viewData('page')['version']])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');
    }
})->with([
    'page' => ['admin.pages.preview', 'page', fn (): Page => PageTranslation::factory()->draft()->create()->page],
    'article' => ['admin.articles.preview', 'article', fn (): Article => ArticleTranslation::factory()->draft()->create()->article],
]);

test('no other address of the panel gets custom css', function () {
    $pages = app(CustomCssPages::class);
    $names = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => preg_match('#^admin(/|$)#', $route->uri()) === 1)
        ->filter(function (RoutingRoute $route) use ($pages): bool {
            $request = Request::create('/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri()));
            $request->setRouteResolver(fn (): RoutingRoute => $route);

            return $pages->includes($request) || ! $pages->isPanel($request);
        })
        ->map(fn (RoutingRoute $route): ?string => $route->getName());

    expect($names->sort()->values()->all())->toBe(['admin.articles.preview', 'admin.pages.preview']);
});

test('a change of the custom css alone reaches open pages and the page cache', function () {
    config([
        'responsecache.enabled' => true,
        'cache.stores.responses' => ['driver' => 'array', 'serialize' => false],
    ]);
    $theme = siteWithCss();
    $before = $this->get('/')->viewData('page')['version'];
    expect(storedResponses())->toHaveCount(1);
    // Not stored again by the event of the model: the key itself has to differ.
    CustomTheme::withoutEvents(fn () => $theme->update(['custom_css' => '.changed { color: teal }']));
    $after = $this->get('/');

    expect($after->viewData('page')['version'])->not->toBe($before)
        ->and(customCssElement($after)['css'])->toBe('.changed { color: teal }');

    // An open tab with the old version loads the page again.
    $this->get('/', ['X-Inertia' => 'true', 'X-Inertia-Version' => $before])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location');
});

test('the css of a draft reaches its author only', function () {
    config([
        'responsecache.enabled' => true,
        'edge-cache.enabled' => true,
        'cache.stores.responses' => ['driver' => 'array', 'serialize' => false],
    ]);
    $theme = siteWithCss();
    // The page of a guest is stored, so an empty store below means something.
    $this->get('/')->assertOk();
    expect(storedResponses())->toHaveCount(1);
    Cache::store('responses')->flush();
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);
    $draft = [ThemeResolver::DRAFT_KEY => [
        'theme_id' => $theme->id, 'source' => null, 'name' => 'Draft', 'settings' => [], 'version' => 'v1',
        'advanced' => ['custom_css' => '.drafted { color: teal }'],
    ]];

    $response = $this->actingAs($holder)->withSession($draft)->get('/')->assertOk();
    expect(customCssElement($response)['css'])->toBe('.drafted { color: teal }')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->has('Cloudflare-CDN-Cache-Control'))->toBeFalse()
        ->and(storedResponses())->toBe([])
        // Protects the way out; the first layer wins with !important.
        ->and($response->getContent())->toMatch('/<style id="theme-preview-guard" nonce="[^"]+">\s*@layer \{.*<\/style>.*id="theme-custom-css"/s');

    // Another administrator, then guests, also with the draft in the session.
    $this->flushSession();
    expect(customCssElement($this->actingAs(User::factory()->admin()->create())->get('/'))['css'])->toBe(SITE_CSS);
    auth()->logout();
    foreach ([$draft, []] as $session) {
        $this->flushSession();
        $response = $this->withSession($session)->get('/');
        expect(customCssElement($response)['css'])->toBe(SITE_CSS)
            ->and($response->getContent())->not->toContain('theme-preview-guard');
    }
});
