<?php

use App\Enums\HomeSectionType;
use App\Models\HomeSection;
use App\Models\MediaAsset;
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

test('the detail offers the contact section only when the language has one enabled', function () {
    Service::factory()->create(['published' => true, 'slug' => 'interiors']);

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page->where('contactUrl', null));

    HomeSection::factory()->ofType(HomeSectionType::Contact)->enabled()->create();

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
});
