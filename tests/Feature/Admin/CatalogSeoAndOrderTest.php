<?php

use App\Models\Project;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
    $this->admin = User::factory()->admin()->create();
});

function catalogPath(string $route, string $slug, ?string $locale = null): string
{
    $locale ??= app(LocalizationConfig::class)->getPublicDefault();

    return (string) parse_url(app(LocalizedUrlGenerator::class)->url($route, ['slug' => $slug], $locale), PHP_URL_PATH);
}

/** @return array<string, mixed> */
function serviceUpdate(Service $service, array $overrides = []): array
{
    return [
        'name' => $service->name,
        'description' => $service->description,
        'slug' => $service->slug,
        'published' => $service->published,
        'updated_at' => $service->fresh()->updated_at->toIso8601String(),
        ...$overrides,
    ];
}

test('the SEO fields of a service reach its public page', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'kitchens']);

    $this->actingAs($this->admin)
        ->put(route('admin.services.update', $service), serviceUpdate($service, [
            'seo_title' => 'Kitchens made to measure',
            'seo_description' => 'Design and fitting in two weeks.',
            'noindex' => true,
        ]))
        ->assertSessionHasNoErrors();

    $this->get(catalogPath('services.show', 'kitchens'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('seoTitle', 'Kitchens made to measure')
        ->where('seoDescription', 'Design and fitting in two weeks.')
        ->where('noindex', true));
});

test('too long SEO texts are rejected and nothing is stored', function () {
    $service = Service::factory()->create();

    $this->actingAs($this->admin)
        ->put(route('admin.services.update', $service), serviceUpdate($service, [
            'seo_title' => str_repeat('a', 71),
            'seo_description' => str_repeat('a', 161),
        ]))
        ->assertSessionHasErrors(['seo_title', 'seo_description']);

    expect($service->fresh()->seo_title)->toBeNull();
});

test('a version hidden from search engines is left out of the sitemap', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'hidden-default', 'noindex' => true]);
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'slug' => 'widoczna']);
    Service::factory()->create(['published' => true, 'slug' => 'listed']);

    $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();

    expect($sitemap)->toContain('listed')
        ->toContain('widoczna')
        ->not->toContain('hidden-default');
});

test('renaming a published service redirects the old address, without chains', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'first']);

    foreach (['second', 'third'] as $slug) {
        $this->actingAs($this->admin)
            ->put(route('admin.services.update', $service), serviceUpdate($service->fresh(), ['slug' => $slug]))
            ->assertSessionHasNoErrors();
    }

    $this->get(catalogPath('services.show', 'first'))->assertStatus(301)->assertRedirect(catalogPath('services.show', 'third'));
    $this->get(catalogPath('services.show', 'second'))->assertStatus(301)->assertRedirect(catalogPath('services.show', 'third'));
    $this->get(catalogPath('services.show', 'third'))->assertOk();
});

test('going back to a former slug serves the page instead of redirecting', function () {
    $service = Service::factory()->create(['published' => true, 'slug' => 'first']);

    foreach (['second', 'first'] as $slug) {
        $this->actingAs($this->admin)
            ->put(route('admin.services.update', $service), serviceUpdate($service->fresh(), ['slug' => $slug]));
    }

    $this->get(catalogPath('services.show', 'first'))->assertOk();
    $this->get(catalogPath('services.show', 'second'))->assertRedirect(catalogPath('services.show', 'first'));
});

test('renaming a draft creates no redirect', function () {
    $service = Service::factory()->create(['published' => false, 'slug' => 'draft']);

    $this->actingAs($this->admin)
        ->put(route('admin.services.update', $service), serviceUpdate($service, ['slug' => 'draft-renamed']))
        ->assertSessionHasNoErrors();

    expect(Redirect::query()->count())->toBe(0);
});

test('the saved order is the public order of services and projects', function (string $model, string $plural) {
    [$first, $second, $third] = $model::factory()->count(3)->create(['published' => true])->all();

    $this->actingAs($this->admin)
        ->put(route("admin.{$plural}.reorder"), ['ids' => [$second->id, $third->id, $first->id]])
        ->assertSessionHasNoErrors();

    $this->get(route("{$plural}.index"))->assertInertia(fn (Assert $page) => $page
        ->where('items.0.title', $second->name)
        ->where('items.1.title', $third->name)
        ->where('items.2.title', $first->name));
})->with([
    'services' => [Service::class, 'services'],
    'projects' => [Project::class, 'projects'],
]);

test('a viewer sees the order but cannot change it', function () {
    [$first, $second] = Service::factory()->count(2)->create()->all();
    $viewer = User::factory()->viewer()->create();

    $this->actingAs($viewer)->get(route('admin.services.order'))->assertOk();
    $this->actingAs($viewer)
        ->put(route('admin.services.reorder'), ['ids' => [$second->id, $first->id]])
        ->assertForbidden();

    expect(Service::query()->pluck('position')->unique()->all())->toBe([0]);
});

test('an order made from an outdated list is rejected', function () {
    [$first] = Service::factory()->count(2)->create()->all();

    $this->actingAs($this->admin)
        ->put(route('admin.services.reorder'), ['ids' => [$first->id]])
        ->assertSessionHasErrors('conflict');

    expect($first->fresh()->position)->toBe(0);
});
