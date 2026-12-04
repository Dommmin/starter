<?php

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

test('the detail links the published services of the project in the page language and the contact section', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'loft']);
    $visible = Service::factory()->create(['published' => true, 'slug' => 'interiors', 'name' => 'Interiors']);
    $draft = Service::factory()->create(['published' => false, 'slug' => 'draft-service']);
    $untranslated = Service::factory()->create(['published' => true, 'slug' => 'only-default']);
    ServiceTranslation::factory()->for($visible)->create(['locale' => 'pl', 'slug' => 'wnetrza', 'name' => 'Wnętrza']);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'slug' => 'poddasze']);
    $project->services()->sync([$visible->id, $draft->id, $untranslated->id]);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->has('services', 2)
        ->where('services.0.title', 'Interiors')
        ->where('services.0.url', route('services.show', ['slug' => 'interiors']))
        ->where('contactUrl', route('home').'#contact'));

    $this->get('/pl/projects/poddasze')->assertInertia(fn ($page) => $page
        ->has('services', 1)
        ->where('services.0.title', 'Wnętrza')
        ->where('services.0.url', url('/pl/services/wnetrza')));
});

test('the detail shares the hreflang alternates of its language versions', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'loft']);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'slug' => 'poddasze']);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->where('i18n.alternateUrls.en', route('projects.show', ['slug' => 'loft']))
        ->where('i18n.alternateUrls.pl', url('/pl/projects/poddasze'))
        ->where('i18n.alternateUrls.x-default', route('projects.show', ['slug' => 'loft'])));
});
