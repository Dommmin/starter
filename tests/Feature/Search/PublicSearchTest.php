<?php

use App\Actions\Search\SearchPublicContent;
use App\Models\ArticleTranslation;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

function suggestions(string $term, ?string $locale = null): TestResponse
{
    $url = $locale === null
        ? route('search.suggestions', ['q' => $term])
        : route('localized.search.suggestions', ['locale' => $locale, 'q' => $term]);

    return test()->getJson($url);
}

test('suggestions list every visible content type that matches, grouped by type', function () {
    PageTranslation::factory()->published()->create(['title' => 'Zebrafish handbook', 'slug' => 'zebrafish-handbook']);
    ArticleTranslation::factory()->published()->create(['title' => 'Zebrafish news', 'slug' => 'zebrafish-news', 'excerpt' => 'About <b>zebrafish</b>.']);
    Project::factory()->create(['published' => true, 'name' => 'Zebrafish tank', 'slug' => 'zebrafish-tank']);
    Service::factory()->create(['published' => true, 'name' => 'Zebrafish care', 'slug' => 'zebrafish-care']);

    suggestions('zebrafish')
        ->assertOk()
        ->assertJsonPath('query', 'zebrafish')
        ->assertJsonCount(4, 'results')
        ->assertJsonPath('results.0.type', 'page')
        ->assertJsonPath('results.0.url', route('pages.show', ['slug' => 'zebrafish-handbook']))
        ->assertJsonPath('results.1.type', 'article')
        ->assertJsonPath('results.1.excerpt', 'About zebrafish.')
        ->assertJsonPath('results.2.url', route('projects.show', ['slug' => 'zebrafish-tank']))
        ->assertJsonPath('results.3.type', 'service');
});

test('drafts, scheduled articles and unpublished records never appear', function () {
    PageTranslation::factory()->draft()->create(['title' => 'Quokka draft page', 'slug' => 'quokka-draft']);
    ArticleTranslation::factory()->draft()->create(['title' => 'Quokka draft article', 'slug' => 'quokka-draft-article']);
    ArticleTranslation::factory()->scheduled()->create(['title' => 'Quokka scheduled', 'slug' => 'quokka-scheduled']);
    Project::factory()->create(['published' => false, 'name' => 'Quokka project', 'slug' => 'quokka-project']);
    Service::factory()->create(['published' => false, 'name' => 'Quokka service', 'slug' => 'quokka-service']);

    suggestions('quokka')->assertOk()->assertJsonCount(0, 'results');
});

test('another language finds only its own translations of published records', function () {
    config(['localization.public_default' => 'en']);
    Project::factory()->create(['published' => true, 'name' => 'Okapi project', 'slug' => 'okapi-project']);
    $visible = Project::factory()->create(['published' => true, 'name' => 'English name', 'slug' => 'english-name']);
    ProjectTranslation::factory()->create(['project_id' => $visible->id, 'locale' => 'pl', 'name' => 'Okapi projekt', 'slug' => 'okapi-projekt']);
    $hidden = Project::factory()->create(['published' => false, 'name' => 'Hidden', 'slug' => 'hidden-project']);
    ProjectTranslation::factory()->create(['project_id' => $hidden->id, 'locale' => 'pl', 'name' => 'Okapi ukryty', 'slug' => 'okapi-ukryty']);
    $service = Service::factory()->create(['published' => true, 'name' => 'Service', 'slug' => 'a-service']);
    ServiceTranslation::factory()->create(['service_id' => $service->id, 'locale' => 'de', 'name' => 'Okapi Dienst', 'slug' => 'okapi-dienst']);
    PageTranslation::factory()->published()->locale('pl')->create(['title' => 'Okapi strona', 'slug' => 'okapi-strona']);
    PageTranslation::factory()->published()->create(['title' => 'Okapi page', 'slug' => 'okapi-page']);

    $pl = suggestions('okapi', 'pl')->assertOk()->json('results');

    expect(collect($pl)->pluck('title')->all())->toBe(['Okapi strona', 'Okapi projekt']);

    $en = suggestions('okapi')->assertOk()->json('results');

    expect(collect($en)->pluck('title')->all())->toBe(['Okapi page', 'Okapi project']);
});

test('LIKE wildcards in the phrase do not match everything', function (string $term) {
    Project::factory()->count(3)->create(['published' => true]);

    suggestions($term)->assertOk()->assertJsonCount(0, 'results');
})->with(['percent' => '%%', 'underscore' => '__', 'backslash' => '\\\\', 'mixed' => '%_%']);

test('a phrase shorter than two characters is not searched', function () {
    Project::factory()->create(['published' => true, 'name' => 'Aardvark', 'slug' => 'aardvark']);

    suggestions('a')->assertOk()->assertJsonCount(0, 'results');
    expect(SearchPublicContent::isSearchable('a'))->toBeFalse()
        ->and(SearchPublicContent::normalize("  ab \n cd  "))->toBe('ab cd');
});

test('the record key is not searchable, so a number cannot reveal a hidden record', function () {
    $hidden = Project::factory()->create(['published' => false, 'name' => 'Hidden', 'problem' => 'x', 'solution' => 'x', 'outcome' => 'x', 'slug' => 'hidden']);

    expect($hidden->toSearchableArray())->not->toHaveKey('id');

    suggestions((string) ($hidden->id + 9000))->assertOk()->assertJsonCount(0, 'results');
});

test('the results page renders for a phrase, an empty phrase and a too short one', function () {
    PageTranslation::factory()->published()->create(['title' => 'Narwhal guide', 'slug' => 'narwhal-guide']);

    $this->get(route('search.index', ['q' => 'narwhal']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('public/search')
            ->where('query', 'narwhal')
            ->where('tooShort', false)
            ->has('results', 1)
            ->where('results.0.title', 'Narwhal guide'));

    $this->get(route('search.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('query', '')->where('tooShort', false)->has('results', 0));

    $this->get(route('search.index', ['q' => 'n']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('tooShort', true)->has('results', 0));
});

test('the phrase must be a short text', function () {
    $this->getJson(route('search.suggestions', ['q' => str_repeat('a', 201)]))->assertUnprocessable();
    $this->getJson(route('search.suggestions', ['q' => ['a']]))->assertUnprocessable();
});

test('with the module off both routes are not found and the header gets no search link', function () {
    config(['modules.search' => false]);

    $this->get(route('search.index'))->assertNotFound();
    suggestions('anything')->assertNotFound();

    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->missing('search'));
});

test('with the module on public pages share the search addresses', function () {
    $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
        ->where('search.url', route('search.index'))
        ->where('search.suggestionsUrl', route('search.suggestions')));
});

test('suggestions are rate limited per address', function () {
    foreach (range(1, 60) as $_) {
        suggestions('zz')->assertOk();
    }

    suggestions('zz')->assertStatus(429);
});
