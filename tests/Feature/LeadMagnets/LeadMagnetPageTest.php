<?php

use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'modules.newsletter' => true,
        'modules.lead_magnets' => true,
    ]);

    $this->magnet = LeadMagnet::factory()->create([
        'slug' => 'checklist',
        'content' => [
            'en' => [
                'title' => 'Launch checklist',
                'description' => 'Everything to check before launch.',
                'cta_label' => 'Download the checklist',
            ],
            'pl' => [
                'title' => 'Lista startowa',
                'description' => 'Wszystko, co sprawdzić przed startem.',
                'cta_label' => 'Pobierz listę',
            ],
        ],
    ]);
});

test('the page of a material is served with its texts in the first HTML', function () {
    $cover = MediaAsset::factory()->withVariants()->create();
    $this->magnet->update(['cover_media_id' => $cover->id]);

    $this->get('/materials/checklist')->assertOk()
        ->assertSee('Launch checklist')
        ->assertSee('Everything to check before launch.')
        ->assertInertia(fn (Assert $page) => $page
            ->component('lead-magnets/show')
            ->where('offer.slug', 'checklist')
            ->where('offer.ctaLabel', 'Download the checklist')
            ->where('locale', 'en')
            ->where('canonical', url('/materials/checklist'))
            ->has('alternates.en')
            ->has('alternates.pl')
            ->where('offer.coverUrl', fn (?string $url): bool => is_string($url) && str_contains($url, $cover->uuid)));
});

test('the page answers in the language of the address', function () {
    $this->get('/pl/materials/checklist')->assertOk()
        ->assertSee('Lista startowa')
        ->assertInertia(fn (Assert $page) => $page
            ->component('lead-magnets/show')
            ->where('offer.title', 'Lista startowa')
            ->where('locale', 'pl'));
});

test('an unknown, switched off or untranslated material is not found', function () {
    LeadMagnet::factory()->disabled()->create(['slug' => 'old']);
    LeadMagnet::factory()->withoutFile()->create(['slug' => 'no-file']);
    LeadMagnet::factory()->create(['slug' => 'unscanned', 'media_asset_id' => MediaAsset::factory()->pdf()->create()->id]);

    $this->get('/materials/old')->assertNotFound();
    $this->get('/materials/no-file')->assertNotFound();
    $this->get('/materials/unscanned')->assertNotFound();
    $this->get('/materials/missing')->assertNotFound();
    $this->get('/materials/Checklist')->assertNotFound();
    $this->get('/de/materials/checklist')->assertNotFound();
});

test('a switched off module hides the page', function () {
    config(['modules.lead_magnets' => false]);

    $this->get('/materials/checklist')->assertNotFound();
});

test('the page is in the sitemap only while the material is on', function () {
    expect($this->get('/sitemap.xml')->assertOk()->getContent())->toContain(url('/materials/checklist'));

    $this->magnet->update(['enabled' => false]);

    expect($this->get('/sitemap.xml')->assertOk()->getContent())->not->toContain(url('/materials/checklist'));
});
