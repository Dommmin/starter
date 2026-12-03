<?php

use App\Models\Service;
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
