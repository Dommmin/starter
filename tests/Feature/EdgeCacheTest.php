<?php

use App\Models\ArticleTranslation;
use App\Models\SiteSetting;
use App\Models\User;

const EDGE_CACHE_HEADER = 'Cloudflare-CDN-Cache-Control';

beforeEach(function () {
    config(['edge-cache.enabled' => true, 'fortify.require_two_factor_for_admin' => false]);
});

test('guest pages of allowed routes are marked for the edge cache and send no cookie', function (string $url) {
    $response = $this->get($url)->assertOk();

    expect($response->headers->get(EDGE_CACHE_HEADER))->toBe('max-age=600')
        ->and($response->headers->get('Cache-Tag'))->toBe('html')
        ->and($response->headers->hasCacheControlDirective('public'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('private'))->toBeFalse()
        ->and($response->headers->getCookies())->toBe([]);
})->with(['home' => '/', 'localized home' => '/pl', 'article list' => '/articles', 'localized article list' => '/pl/articles']);

test('a published article is marked for the edge cache', function () {
    ArticleTranslation::factory()->published(now()->subDay())->create(['slug' => 'hello']);

    $response = $this->get('/articles/hello')->assertOk();

    expect($response->headers->get(EDGE_CACHE_HEADER))->toBe('max-age=600')
        ->and($response->headers->getCookies())->toBe([]);
});

test('a cacheable request writes no session', function () {
    config(['session.driver' => 'database']);

    $this->get('/')->assertOk()->assertHeader(EDGE_CACHE_HEADER);

    $this->assertDatabaseCount('sessions', 0);
});

test('with the switch off a guest keeps the session, its cookie and the private response', function () {
    config(['edge-cache.enabled' => false, 'session.driver' => 'database']);

    $response = $this->get('/')->assertOk()->assertCookie((string) config('session.cookie'));

    expect($response->headers->has(EDGE_CACHE_HEADER))->toBeFalse()
        ->and($response->headers->has('Cache-Tag'))->toBeFalse()
        ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse();

    $this->assertDatabaseCount('sessions', 1);
});

test('a response that depends on the visitor or the site state is never marked', function (string $case) {
    match ($case) {
        'coming soon' => SiteSetting::factory()->create(['coming_soon' => true]),
        'maintenance' => SiteSetting::factory()->create(['maintenance' => true]),
        'demo' => config(['demo.enabled' => true]),
        default => null,
    };

    $response = match ($case) {
        'session cookie' => $this->withCookie((string) config('session.cookie'), 'session-id')->get('/'),
        'remember cookie' => $this->withCookie('remember_web_0123456789abcdef', 'token')->get('/'),
        'appearance cookie' => $this->withUnencryptedCookie('appearance', 'dark')->get('/'),
        'consent cookie' => $this->withUnencryptedCookie('cookie_consent', '{}')->get('/'),
        'inertia visit' => $this->get('/', ['X-Inertia' => 'true']),
        'authorization header' => $this->get('/', ['Authorization' => 'Bearer token']),
        'route outside the list' => $this->get(route('login')),
        default => $this->get('/'),
    };

    expect($response->headers->has(EDGE_CACHE_HEADER))->toBeFalse()
        ->and($response->headers->has('Cache-Tag'))->toBeFalse()
        ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse();
})->with([
    'session cookie',
    'remember cookie',
    'appearance cookie',
    'consent cookie',
    'inertia visit',
    'authorization header',
    'route outside the list',
    'coming soon',
    'maintenance',
    'demo',
]);

test('a signed-in user never gets a page marked for the edge cache', function (string $url) {
    $response = $this->actingAs(User::factory()->create())->get($url)->assertOk();

    expect($response->headers->has(EDGE_CACHE_HEADER))->toBeFalse()
        ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse();
})->with(['home' => '/', 'localized home' => '/pl', 'article list' => '/articles']);

test('an allowed route stays stateless but unmarked when its response is not a 200', function () {
    $response = $this->get('/articles/missing')->assertNotFound();

    expect($response->headers->has(EDGE_CACHE_HEADER))->toBeFalse()
        ->and($response->headers->getCookies())->toBe([]);
});
