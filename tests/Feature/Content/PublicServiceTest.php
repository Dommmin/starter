<?php

use App\Enums\HomeSectionType;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Inertia\Testing\AssertableInertia as Assert;

test('the public list shows only published services, newest first', function () {
    $older = Service::factory()->create(['published' => true]);
    $newer = Service::factory()->create(['published' => true]);
    Service::factory()->create(['published' => false]);

    $this->get(route('services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('public/services/index')
            ->has('items', 2)
            ->where('items.0.url', route('services.show', ['slug' => $newer->slug]))
            ->where('items.1.url', route('services.show', ['slug' => $older->slug]))
            ->where('pagination.total', 2)
        );
});

test('a public list page beyond the last page is not found', function () {
    $this->get(route('services.index', ['page' => 2]))->assertNotFound();
});

test('a published service renders with its canonical default-locale URL', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'visible-record']);

    $this->get(route('services.show', ['slug' => 'visible-record']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('public/services/show')
            ->where('title', $service->name)
            ->where('canonical', route('services.show', ['slug' => 'visible-record']))
            ->where('listUrl', route('services.index'))
        );
});

test('unpublished and unknown services are the same 404', function () {
    Service::factory()->create(['published' => false, 'slug' => 'hidden-record']);

    $this->get(route('services.show', ['slug' => 'hidden-record']))->assertNotFound();
    $this->get(route('services.show', ['slug' => 'no-such-record']))->assertNotFound();
});

test('the sitemap lists the public list and published services but never drafts', function () {
    Service::factory()->create(['published' => true, 'slug' => 'in-sitemap']);
    Service::factory()->create(['published' => false, 'slug' => 'not-in-sitemap']);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)
        ->toContain('<loc>'.route('services.index').'</loc>')
        ->toContain('<loc>'.route('services.show', ['slug' => 'in-sitemap']).'</loc>')
        ->not->toContain('not-in-sitemap');
});

test('the list and the detail carry the cover with its alt text, and none without a cover', function () {
    $cover = MediaAsset::factory()->withVariants()->create(['alt' => 'A bright room']);
    Service::factory()->create(['published' => true, 'slug' => 'with-cover', 'cover_media_id' => $cover->id]);
    Service::factory()->create(['published' => true, 'slug' => 'no-cover', 'cover_media_id' => null]);

    $this->get(route('services.index'))->assertInertia(fn ($page) => $page
        ->has('items', 2)
        ->whereNot('items.1.cover', null)
        ->where('items.1.coverAlt', 'A bright room')
        ->where('items.0.cover', null)
    );
    $this->get(route('services.show', ['slug' => 'with-cover']))->assertInertia(fn ($page) => $page
        ->whereNot('cover', null)->where('coverAlt', 'A bright room'));
    $this->get(route('services.show', ['slug' => 'no-cover']))->assertInertia(fn ($page) => $page
        ->where('cover', null)->where('coverAlt', ''));
});

test('the list and the detail offer the contact section only when the language has one enabled', function () {
    Service::factory()->create(['published' => true, 'slug' => 'interiors']);

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page->where('contactUrl', null));
    $this->get('/services')->assertInertia(fn ($page) => $page->where('contactUrl', null));

    HomeSection::factory()->ofType(HomeSectionType::Contact)->enabled()->create();

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
    $this->get('/services')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
});

test('only a closing action in the current translation replaces the default enquiry', function () {
    $action = ['type' => 'ctaButton', 'attrs' => ['label' => 'Contact', 'href' => '/contact']];
    $paragraph = ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'More information']]];
    $service = Service::factory()->create([
        'published' => true, 'slug' => 'consulting',
        'body' => ['type' => 'doc', 'content' => [$paragraph, $action]],
    ]);
    ServiceTranslation::factory()->for($service)->create([
        'locale' => 'pl', 'slug' => 'doradztwo',
        'body' => ['type' => 'doc', 'content' => [$action, $paragraph]],
    ]);

    $this->get('/services/consulting')->assertInertia(fn (Assert $page) => $page->where('endsWithAction', true));
    $this->get('/pl/services/doradztwo')->assertInertia(fn (Assert $page) => $page->where('endsWithAction', false));
});

test('the detail renders the body of the page language below the description', function () {
    $body = fn (string $text): array => ['type' => 'doc', 'content' => [
        ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => $text]]],
    ]];
    $service = Service::factory()->create(['published' => true, 'slug' => 'kitchens', 'description' => 'Summary', 'body' => $body('English chapter')]);
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'slug' => 'kuchnie', 'body' => $body('Polski rozdział')]);
    Service::factory()->create(['published' => true, 'slug' => 'plain']);

    $this->get('/services/kitchens')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', 'Summary')
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'English chapter') && str_contains((string) $html, '<h2')));
    $this->get('/pl/services/kuchnie')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'Polski rozdział') && ! str_contains((string) $html, 'English')));
    $this->get('/services/plain')->assertInertia(fn (Assert $page) => $page->where('bodyHtml', null));
});

test('the detail lists the published projects of the service in catalog order', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'roofing']);
    $second = Project::factory()->create(['published' => true, 'name' => 'Second']);
    $first = Project::factory()->create(['published' => true, 'name' => 'First']);
    $draft = Project::factory()->create(['published' => false]);
    Project::factory()->create(['published' => true]);
    $second->forceFill(['position' => 2])->save();
    $first->forceFill(['position' => 1])->save();

    foreach ([$second, $first, $draft] as $project) {
        $project->services()->attach($service);
    }

    $this->get(route('services.show', ['slug' => 'roofing']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('projects', 2)
        ->where('projects.0.title', 'First')
        ->where('projects.0.url', route('projects.show', ['slug' => $first->slug]))
        ->where('projects.1.title', 'Second'));
});

test('the detail lists only the projects that exist in the page language', function () {
    $service = Service::factory()->create(['published' => true]);
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'slug' => 'dachy']);
    $translated = Project::factory()->create(['published' => true]);
    $untranslated = Project::factory()->create(['published' => true]);
    $draft = Project::factory()->create(['published' => false]);
    ProjectTranslation::factory()->for($translated)->create(['locale' => 'pl', 'slug' => 'hala', 'name' => 'Hala']);
    ProjectTranslation::factory()->for($draft)->create(['locale' => 'pl', 'slug' => 'szkic']);

    foreach ([$translated, $untranslated, $draft] as $project) {
        $project->services()->attach($service);
    }

    $this->get('/pl/services/dachy')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('projects', 1)
        ->where('projects.0.title', 'Hala')
        ->where('projects.0.url', url('/pl/projects/hala')));
});

test('a service without projects carries an empty list', function () {
    Service::factory()->create(['published' => true, 'slug' => 'lonely']);

    $this->get(route('services.show', ['slug' => 'lonely']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->has('projects', 0));
});
