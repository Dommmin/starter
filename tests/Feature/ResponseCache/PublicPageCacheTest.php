<?php

use App\Models\ArticleTranslation;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config([
        'responsecache.enabled' => true,
        'responsecache.debug.enabled' => true,
        'cache.stores.responses' => ['driver' => 'array', 'serialize' => false],
        'fortify.require_two_factor_for_admin' => false,
        'inertia.ssr.enabled' => false,
    ]);
    Cache::store('responses')->clear();
});

function cachedPage(string $title = 'First title', string $slug = 'about'): PageTranslation
{
    return PageTranslation::factory()->for(Page::factory())->locale('en')->published()->create(['slug' => $slug, 'title' => $title]);
}

/** Changes the title without model events, so nothing clears the cache. */
function retitleQuietly(PageTranslation $translation, string $title): void
{
    PageTranslation::query()->whereKey($translation->id)->toBase()->update(['title' => $title]);
}

function cacheStatus(TestResponse $response): string
{
    return $response->headers->get('X-Cache-Status') === 'HIT' ? 'HIT' : 'MISS';
}

/** Without signing out, which saves the user and would clear the cache by itself. */
function becomeGuest(): void
{
    auth()->forgetGuards();
    session()->flush();
}

function formToken(TestResponse $response): string
{
    preg_match('/"token":"([^"]+)"/', (string) $response->getContent(), $found);

    return stripslashes($found[1] ?? '');
}

test('a guest gets the second view of a public page from the cache', function () {
    $translation = cachedPage();

    $this->get('/about')->assertOk()->assertSee('First title');
    retitleQuietly($translation, 'Second title');
    $second = $this->get('/about')->assertOk()->assertSee('First title');

    expect(cacheStatus($second))->toBe('HIT');
});

test('every cached view carries its own script nonce matching the policy', function (bool $reportOnly) {
    config(['csp.report_only' => $reportOnly]);
    cachedPage();
    $header = $reportOnly ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';

    $nonces = [];
    foreach ([1, 2, 3] as $view) {
        $response = $this->get('/about')->assertOk();
        $nonce = Vite::cspNonce();

        expect($response->headers->get($header))->toContain("'nonce-{$nonce}'")
            ->and($response->getContent())->toContain('nonce="'.$nonce.'"');

        foreach ($nonces as $earlier) {
            expect($response->getContent())->not->toContain($earlier);
        }
        $nonces[] = $nonce;
    }

    expect(cacheStatus($response))->toBe('HIT');
})->with(['report only' => true, 'enforced' => false]);

test('every cached view carries a fresh contact form token', function () {
    $this->get('/')->assertOk();
    $this->travel(10)->minutes();
    $second = $this->get('/')->assertOk();

    expect(cacheStatus($second))->toBe('HIT')
        ->and(decrypt(formToken($second)))->toBe(now()->getTimestamp());
});

test('a signed-in user never gets or fills the guest cache', function () {
    $translation = cachedPage();
    $user = User::factory()->create(['name' => 'Private Person']);
    $this->get('/about')->assertOk();
    retitleQuietly($translation, 'Second title');

    $own = $this->actingAs($user)->get('/about')->assertOk()->assertSee('Second title')->assertSee('Private Person');
    expect(cacheStatus($own))->toBe('MISS');

    becomeGuest();
    $this->get('/about')->assertOk()->assertSee('First title')->assertDontSee('Private Person');
});

test('a page with a message for this visitor is neither read from nor written to the cache', function () {
    cachedPage();
    $this->get('/about')->assertOk();

    $withMessage = $this->withSession(['inertia.flash_data' => ['toast' => ['type' => 'success', 'message' => 'Only for you']]])
        ->get('/about')->assertOk()->assertSee('Only for you');
    expect(cacheStatus($withMessage))->toBe('MISS');

    $this->flushSession();
    $this->get('/about')->assertOk()->assertDontSee('Only for you');
});

test('the colour preference of one visitor does not leak to another', function () {
    cachedPage();

    $dark = $this->withUnencryptedCookie('appearance', 'dark')->get('/about')->assertOk();
    expect($dark->getContent())->toContain('class="dark"');

    $light = $this->withUnencryptedCookie('appearance', 'light')->get('/about')->assertOk();
    expect(cacheStatus($light))->toBe('MISS')
        ->and($light->getContent())->not->toContain('class="dark"');
});

test('unknown query strings and pages outside the public list are not cached', function (string $url) {
    cachedPage();

    $this->get($url);

    expect(cacheStatus($this->get($url)))->toBe('MISS');
})->with([
    'tracking parameter' => '/about?utm_source=mail',
    'sign in' => '/login',
    'missing page' => '/nowhere',
]);

test('saving content clears the cache', function () {
    $translation = cachedPage();
    $this->get('/about')->assertOk();

    $translation->update(['title' => 'Second title']);

    $this->get('/about')->assertOk()->assertSee('Second title');
});

test('a change made by a signed-in user clears the cache even without model events', function () {
    $translation = cachedPage();
    $user = User::factory()->create();
    $this->get('/about')->assertOk();
    retitleQuietly($translation, 'Second title');

    $this->actingAs($user)
        ->patch(route('admin-locale.update'), ['locale' => 'en'])
        ->assertSessionHasNoErrors();
    becomeGuest();

    $this->get('/about')->assertOk()->assertSee('Second title');
});

test('a scheduled article appears on time although the list was cached', function () {
    $article = ArticleTranslation::factory()->locale('en')->published()->create([
        'title' => 'Coming later',
        'published_at' => now()->addMinutes(5),
    ]);

    $this->get('/articles')->assertOk()->assertDontSee($article->title);
    $this->travel(6)->minutes();

    $this->get('/articles')->assertOk()->assertSee($article->title);
});
