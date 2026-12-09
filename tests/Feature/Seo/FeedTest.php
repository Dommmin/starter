<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ArticleTranslation;
use App\Models\SiteSetting;

test('the feed lists published articles of the default locale as valid RSS without cookies', function () {
    ArticleTranslation::factory()->published(now()->subDay())->locale('en')->create([
        'title' => 'Fresh & new',
        'slug' => 'fresh-and-new',
        'excerpt' => 'Short <b>summary</b>',
    ]);
    ArticleTranslation::factory()->published()->locale('pl')->create(['title' => 'Polski wpis', 'slug' => 'polski-wpis']);
    ArticleTranslation::factory()->draft()->locale('en')->create(['title' => 'Secret draft', 'slug' => 'secret-draft']);
    ArticleTranslation::factory()->scheduled()->locale('en')->create(['title' => 'Later', 'slug' => 'later']);

    $response = $this->get('/feed.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8')
        ->assertHeaderMissing('Set-Cookie');
    expect($response->headers->get('Cache-Control'))->toContain('public')->toContain('max-age=3600');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();
    expect((string) $xml['version'])->toBe('2.0');

    $titles = array_map('strval', $xml->xpath('//item/title'));
    expect($titles)->toBe(['Fresh & new']);
    expect((string) $xml->xpath('//item/link')[0])->toBe(url('/articles/fresh-and-new'));
    expect((string) $xml->xpath('//item/description')[0])->toBe('Short summary');
    expect((string) $xml->xpath('//channel/language')[0])->toBe('en');
});

test('an extra public locale has its own feed with its own articles', function () {
    ArticleTranslation::factory()->published()->locale('en')->create(['title' => 'English post', 'slug' => 'english-post']);
    ArticleTranslation::factory()->published()->locale('pl')->create(['title' => 'Polski wpis', 'slug' => 'polski-wpis']);

    $xml = simplexml_load_string($this->get('/pl/feed.xml')->assertOk()->getContent());

    expect(array_map('strval', $xml->xpath('//item/title')))->toBe(['Polski wpis']);
    expect((string) $xml->xpath('//item/link')[0])->toBe(url('/pl/articles/polski-wpis'));
});

test('a site in coming soon or noindex mode publishes an empty feed and does not advertise it', function (string $flag) {
    SiteSetting::factory()->create([$flag => true]);
    ArticleTranslation::factory()->published()->locale('en')->create(['title' => 'Hidden post', 'slug' => 'hidden-post']);

    $response = $this->get('/feed.xml')->assertOk();

    expect($response->getContent())->not->toContain('Hidden post');
    expect(simplexml_load_string($response->getContent())->xpath('//item'))->toBe([]);
    expect(app(HandleInertiaRequests::class)->share(request())['seo']->feedUrl)->toBeNull();
})->with(['coming_soon', 'noindex']);

test('the feed route does not exist for a locale that is not public', function () {
    $this->get('/xx/feed.xml')->assertNotFound();
});

test('the shared seo prop points to the feed of the current locale', function () {
    $this->get('/pl')->assertInertia(fn ($page) => $page->where('seo.feedUrl', url('/pl/feed.xml')));
    $this->get('/')->assertInertia(fn ($page) => $page->where('seo.feedUrl', url('/feed.xml')));
});
