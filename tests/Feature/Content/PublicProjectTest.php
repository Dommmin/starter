<?php

use App\Enums\HomeSectionType;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Inertia\Testing\AssertableInertia as Assert;

test('the public list shows only published projects, newest first', function () {
    $older = Project::factory()->create(['published' => true]);
    $newer = Project::factory()->create(['published' => true]);
    Project::factory()->create(['published' => false]);

    $this->get(route('projects.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('public/projects/index')
            ->has('items', 2)
            ->where('items.0.url', route('projects.show', ['slug' => $newer->slug]))
            ->where('items.1.url', route('projects.show', ['slug' => $older->slug]))
            ->where('pagination.total', 2)
        );
});

test('a public list page beyond the last page is not found', function () {
    $this->get(route('projects.index', ['page' => 2]))->assertNotFound();
});

test('a published project renders with its canonical default-locale URL', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'visible-record']);

    $this->get(route('projects.show', ['slug' => 'visible-record']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('public/projects/show')
            ->where('title', $project->name)
            ->where('canonical', route('projects.show', ['slug' => 'visible-record']))
            ->where('listUrl', route('projects.index'))
        );
});

test('unpublished and unknown projects are the same 404', function () {
    Project::factory()->create(['published' => false, 'slug' => 'hidden-record']);

    $this->get(route('projects.show', ['slug' => 'hidden-record']))->assertNotFound();
    $this->get(route('projects.show', ['slug' => 'no-such-record']))->assertNotFound();
});

test('the sitemap lists the public list and published projects but never drafts', function () {
    Project::factory()->create(['published' => true, 'slug' => 'in-sitemap']);
    Project::factory()->create(['published' => false, 'slug' => 'not-in-sitemap']);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)
        ->toContain('<loc>'.route('projects.index').'</loc>')
        ->toContain('<loc>'.route('projects.show', ['slug' => 'in-sitemap']).'</loc>')
        ->not->toContain('not-in-sitemap');
});

test('the list and the detail carry the cover with its alt text, and none without a cover', function () {
    $cover = MediaAsset::factory()->withVariants()->create(['alt' => 'A bright room']);
    Project::factory()->create(['published' => true, 'slug' => 'with-cover', 'cover_media_id' => $cover->id]);
    Project::factory()->create(['published' => true, 'slug' => 'no-cover', 'cover_media_id' => null]);

    $this->get(route('projects.index'))->assertInertia(fn ($page) => $page
        ->has('items', 2)
        ->whereNot('items.1.cover', null)
        ->where('items.1.coverAlt', 'A bright room')
        ->where('items.0.cover', null)
    );
    $this->get(route('projects.show', ['slug' => 'with-cover']))->assertInertia(fn ($page) => $page
        ->whereNot('cover', null)->where('coverAlt', 'A bright room'));
    $this->get(route('projects.show', ['slug' => 'no-cover']))->assertInertia(fn ($page) => $page
        ->where('cover', null)->where('coverAlt', ''));
});

test('the detail carries the problem, solution and outcome in the page language', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'loft', 'problem' => 'P', 'solution' => 'S', 'outcome' => 'O']);
    ProjectTranslation::factory()->for($project)->create([
        'locale' => 'pl', 'slug' => 'poddasze', 'name' => 'Poddasze', 'problem' => 'Pp', 'solution' => 'Ss', 'outcome' => 'Oo',
    ]);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->where('summary', 'P')->where('solution', 'S')->where('outcome', 'O'));
    $this->get('/pl/projects/poddasze')->assertInertia(fn ($page) => $page
        ->where('summary', 'Pp')->where('solution', 'Ss')->where('outcome', 'Oo'));
});

test('the detail links the published services of the project in the page language, in catalog order', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'loft']);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'slug' => 'poddasze', 'name' => 'Poddasze']);

    $second = Service::factory()->create(['published' => true, 'slug' => 'lighting', 'name' => 'Lighting', 'position' => 2]);
    $first = Service::factory()->create(['published' => true, 'slug' => 'interiors', 'name' => 'Interiors', 'position' => 1]);
    $draft = Service::factory()->create(['published' => false, 'slug' => 'draft', 'name' => 'Draft', 'position' => 3]);
    ServiceTranslation::factory()->for($first)->create(['locale' => 'pl', 'slug' => 'wnetrza', 'name' => 'Wnętrza']);
    $project->services()->sync([$second->id, $first->id, $draft->id]);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->has('services', 2)
        ->where('services.0', ['title' => 'Interiors', 'url' => route('services.show', ['slug' => 'interiors'])])
        ->where('services.1.title', 'Lighting'));

    // Only the service that exists in Polish is linked on the Polish page.
    $this->get('/pl/projects/poddasze')->assertInertia(fn ($page) => $page
        ->has('services', 1)
        ->where('services.0.title', 'Wnętrza'));
});

test('the list and the detail offer the contact section only when the language has one enabled', function () {
    Project::factory()->create(['published' => true, 'slug' => 'loft']);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page->where('contactUrl', null));
    $this->get('/projects')->assertInertia(fn ($page) => $page->where('contactUrl', null));

    HomeSection::factory()->ofType(HomeSectionType::Contact)->enabled()->create();

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
    $this->get('/projects')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
});

test('the detail renders the body of the page language and no empty story fields', function () {
    $paragraph = fn (string $text): array => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]]];
    $project = Project::factory()->create([
        'published' => true, 'slug' => 'loft', 'problem' => null, 'solution' => null, 'outcome' => null, 'body' => $paragraph('English body'),
    ]);
    ProjectTranslation::factory()->for($project)->create([
        'locale' => 'pl', 'slug' => 'poddasze', 'problem' => null, 'solution' => null, 'outcome' => null, 'body' => $paragraph('Polska treść'),
    ]);

    $this->get('/projects/loft')->assertOk()->assertInertia(fn ($page) => $page
        ->where('summary', null)->where('solution', null)->where('outcome', null)
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'English body'))
        ->where('seoDescription', 'English body'));
    $this->get('/pl/projects/poddasze')->assertOk()->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'Polska treść')));
});

test('a project without a body has none and a body image whose asset is gone is left out', function () {
    Project::factory()->create(['published' => true, 'slug' => 'plain']);
    $image = MediaAsset::factory()->withVariants()->create();
    Project::factory()->create(['published' => true, 'slug' => 'gallery', 'body' => ['type' => 'doc', 'content' => [
        ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Before']]],
        ['type' => 'image', 'attrs' => ['mediaId' => $image->id, 'alt' => 'Room']],
    ]]]);

    $this->get('/projects/plain')->assertInertia(fn ($page) => $page->where('bodyHtml', null));
    $this->get('/projects/gallery')->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, '<img')));

    $image->delete();

    $this->get('/projects/gallery')->assertOk()->assertInertia(fn ($page) => $page
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, 'Before') && ! str_contains((string) $html, '<img')));
});

test('project navigation follows the published catalog in the current language', function () {
    $previous = Project::factory()->create(['published' => true, 'position' => 1]);
    $current = Project::factory()->create(['published' => true, 'position' => 2]);
    Project::factory()->create(['published' => false, 'position' => 3]);
    $next = Project::factory()->create(['published' => true, 'position' => 4]);

    $this->get(route('projects.show', ['slug' => $current->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('previousProject.title', $previous->name)
            ->where('nextProject.title', $next->name));

    ProjectTranslation::factory()->for($current)->create(['locale' => 'pl', 'slug' => 'realizacja']);
    $this->get('/pl/projects/realizacja')->assertInertia(fn (Assert $page) => $page
        ->where('previousProject', null)->where('nextProject', null));
});
