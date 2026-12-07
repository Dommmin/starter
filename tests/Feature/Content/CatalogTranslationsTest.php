<?php

use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/** @return array<string, mixed> */
function servicePayloadWith(array $translations, array $overrides = []): array
{
    return ['name' => 'Kitchens', 'description' => 'Built to measure.', 'slug' => 'kitchens', 'published' => true, 'translations' => $translations, ...$overrides];
}

/** @return array<string, mixed> */
function projectPayloadWith(array $translations, array $overrides = []): array
{
    return [
        'name' => 'Loft', 'problem' => 'Little room.', 'solution' => 'Built-ins.', 'outcome' => 'Order.',
        'slug' => 'loft', 'published' => true, 'translations' => $translations, ...$overrides,
    ];
}

$polishService = ['name' => 'Kuchnie', 'description' => 'Na wymiar.', 'slug' => 'kuchnie'];
$polishProject = ['name' => 'Poddasze', 'problem' => 'Mało miejsca.', 'solution' => 'Zabudowa.', 'outcome' => 'Porządek.', 'slug' => 'poddasze'];

describe('admin form', function () use ($polishService, $polishProject) {
    test('a service is stored with its translations; a blank entry means no translation', function () use ($polishService) {
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith([
            'pl' => $polishService,
            'de' => ['name' => '', 'description' => '', 'slug' => ''],
        ]))->assertSessionHasNoErrors();

        $service = Service::query()->where('slug', 'kitchens')->firstOrFail();
        expect($service->translations->pluck('slug', 'locale')->all())->toBe(['pl' => 'kuchnie']);
    });

    test('a project is stored with its translations and an update syncs them', function () use ($polishProject) {
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->post(route('admin.projects.store'), projectPayloadWith(['pl' => $polishProject]))
            ->assertSessionHasNoErrors();
        $project = Project::query()->where('slug', 'loft')->firstOrFail();
        expect($project->translations->pluck('name', 'locale')->all())->toBe(['pl' => 'Poddasze']);

        $german = ['name' => 'Dachboden', 'problem' => 'Wenig Platz.', 'solution' => 'Einbauten.', 'outcome' => 'Ordnung.', 'slug' => 'dachboden'];
        $this->actingAs($editor)->put(route('admin.projects.update', $project), projectPayloadWith(
            ['de' => $german],
            ['updated_at' => $project->updated_at?->toIso8601String()],
        ))->assertSessionHasNoErrors();

        expect($project->translations()->pluck('slug', 'locale')->all())->toBe(['de' => 'dachboden']);
    });

    test('an update without a translations key leaves the stored ones', function () use ($polishService) {
        $editor = User::factory()->editor()->create();
        $service = Service::factory()->create(['slug' => 'kitchens']);
        ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', ...$polishService]);
        $payload = servicePayloadWith([], ['updated_at' => $service->updated_at?->toIso8601String()]);
        unset($payload['translations']);

        $this->actingAs($editor)->put(route('admin.services.update', $service), $payload)->assertSessionHasNoErrors();

        expect($service->translations()->count())->toBe(1);
    });

    test('a translation slug is unique per language and checked against the format', function () use ($polishService) {
        $editor = User::factory()->editor()->create();
        ServiceTranslation::factory()->create(['locale' => 'pl', 'slug' => 'kuchnie']);

        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['pl' => $polishService]))
            ->assertSessionHasErrors(['translations.pl.slug']);
        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['pl' => [...$polishService, 'slug' => 'Bad Slug']]))
            ->assertSessionHasErrors(['translations.pl.slug']);

        // The same slug in another language is a different URL.
        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['de' => $polishService]))
            ->assertSessionHasNoErrors();
        // Only the factory's own service and the one just stored exist; the failed attempts stored nothing.
        expect(Service::query()->count())->toBe(2);
    });

    test('a language that is not public or is the default one is rejected', function () use ($polishService) {
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['fr' => $polishService]))
            ->assertSessionHasErrors(['translations']);
        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['en' => $polishService]))
            ->assertSessionHasErrors(['translations']);

        expect(Service::query()->count())->toBe(0)->and(ServiceTranslation::query()->count())->toBe(0);
    });

    test('a half-filled translation is rejected and nothing is stored', function () {
        $editor = User::factory()->editor()->create();

        $this->actingAs($editor)->post(route('admin.services.store'), servicePayloadWith(['pl' => ['name' => 'Kuchnie', 'description' => '', 'slug' => '']]))
            ->assertSessionHasErrors(['translations.pl.description']);

        expect(Service::query()->count())->toBe(0);
    });

    test('the edit screen lists the translations and the languages to fill', function () use ($polishService) {
        $editor = User::factory()->editor()->create();
        $service = Service::factory()->create();
        ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', ...$polishService]);

        $this->actingAs($editor)->get(route('admin.services.edit', $service))
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('admin/services/edit', false)
                ->where('service.translations.0.locale', 'pl')
                ->where('service.translations.0.slug', 'kuchnie')
                ->where('locales.default', 'en')
                ->has('locales.available', 3)
            );
    });
});

describe('public pages', function () use ($polishService, $polishProject) {
    test('a translated service has its own URL, canonical and hreflang set', function () use ($polishService) {
        $service = Service::factory()->create(['published' => true, 'slug' => 'kitchens']);
        ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', ...$polishService]);

        $this->get('/pl/services/kuchnie')
            ->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia
                ->component('public/services/show')
                ->where('title', 'Kuchnie')
                ->where('canonical', url('/pl/services/kuchnie'))
                ->where('listUrl', url('/pl/services'))
                ->where('i18n.alternateUrls', [
                    'en' => url('/services/kitchens'),
                    'pl' => url('/pl/services/kuchnie'),
                    'x-default' => url('/services/kitchens'),
                ])
            );

        $this->get('/services/kitchens')->assertInertia(fn (Assert $inertia) => $inertia
            ->where('i18n.alternateUrls.pl', url('/pl/services/kuchnie'))
            ->where('canonical', url('/services/kitchens'))
        );
    });

    test('a record with one language has no hreflang set', function () {
        Service::factory()->create(['published' => true, 'slug' => 'kitchens']);

        $this->get('/services/kitchens')->assertInertia(fn (Assert $inertia) => $inertia->where('i18n.alternateUrls', []));
    });

    test('another language shows only translated items, never the default text', function () use ($polishService) {
        $translated = Service::factory()->create(['published' => true, 'slug' => 'kitchens']);
        ServiceTranslation::factory()->for($translated)->create(['locale' => 'pl', ...$polishService]);
        $untranslated = Service::factory()->create(['published' => true, 'slug' => 'wardrobes']);
        $hidden = Service::factory()->create(['published' => false, 'slug' => 'drafts']);
        ServiceTranslation::factory()->for($hidden)->create(['locale' => 'pl', 'slug' => 'szkice']);

        $this->get('/pl/services')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.title', 'Kuchnie')
            ->where('items.0.url', url('/pl/services/kuchnie'))
            ->where('pagination.total', 1)
        );

        $this->get('/pl/services/wardrobes')->assertNotFound();
        $this->get('/pl/services/kitchens')->assertNotFound();
        $this->get('/pl/services/szkice')->assertNotFound();
        $this->get('/services/kuchnie')->assertNotFound();
        expect($untranslated->exists)->toBeTrue();
    });

    test('a translated project renders and links its languages', function () use ($polishProject) {
        $project = Project::factory()->create(['published' => true, 'slug' => 'loft']);
        ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', ...$polishProject]);

        $this->get('/pl/projects/poddasze')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
            ->component('public/projects/show')
            ->where('title', 'Poddasze')
            ->where('summary', 'Mało miejsca.')
            ->where('i18n.alternateUrls.en', url('/projects/loft'))
        );
        $this->get('/pl/projects')->assertInertia(fn (Assert $inertia) => $inertia->has('items', 1)->where('items.0.title', 'Poddasze'));

        $project->update(['published' => false]);
        $this->get('/pl/projects/poddasze')->assertNotFound();
    });

    test('the sitemap lists every language of a record with reciprocal alternates', function () use ($polishService) {
        $service = Service::factory()->create(['published' => true, 'slug' => 'kitchens']);
        ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', ...$polishService]);
        Service::factory()->create(['published' => true, 'slug' => 'wardrobes']);

        $xml = simplexml_load_string($this->get('/sitemap.xml')->assertOk()->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
        $links = fn (string $loc): array => collect($xml->xpath('//s:url[s:loc="'.$loc.'"]/x:link'))
            ->mapWithKeys(fn ($link): array => [(string) $link['hreflang'] => (string) $link['href']])->all();

        expect($links(url('/pl/services/kuchnie')))->toBe([
            'en' => url('/services/kitchens'), 'pl' => url('/pl/services/kuchnie'), 'x-default' => url('/services/kitchens'),
        ])
            ->and($links(url('/services/kitchens')))->toHaveKey('pl')
            ->and($links(url('/services/wardrobes')))->toBe([])
            ->and($xml->xpath('//s:url[s:loc="'.url('/pl/services/wardrobes').'"]'))->toBe([])
            ->and($links(url('/pl/services')))->toHaveKey('en');
    });
});
