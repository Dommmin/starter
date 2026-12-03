<?php

use App\Models\Project;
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
