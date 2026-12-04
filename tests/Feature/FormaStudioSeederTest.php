<?php

use App\Enums\HomeSectionType;
use App\Enums\MenuLocation;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\SiteSetting;
use Database\Seeders\FormaStudioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the Forma Studio demo has three services and three projects in two languages, each project linked to a service', function () {
    $this->seed(FormaStudioSeeder::class);

    expect(Service::query()->where('published', true)->count())->toBe(3)
        ->and(Project::query()->where('published', true)->count())->toBe(3)
        ->and(ServiceTranslation::query()->where('locale', 'en')->count())->toBe(3)
        ->and(ProjectTranslation::query()->where('locale', 'en')->count())->toBe(3);

    // The language versions have their own slugs, so the URLs differ per language.
    foreach (Service::query()->with('translations')->get() as $service) {
        expect($service->translations->first()->slug)->not->toBe($service->slug);
    }

    foreach (Project::query()->with(['translations', 'services'])->get() as $project) {
        expect($project->translations->first()->slug)->not->toBe($project->slug)
            ->and($project->services)->not->toBeEmpty();
    }
});

test('seeding the Forma Studio demo twice adds nothing', function () {
    $this->seed(FormaStudioSeeder::class);
    $counts = [Service::query()->count(), Project::query()->count(), ServiceTranslation::query()->count(), ProjectTranslation::query()->count(), HomeSection::query()->count(), MenuItem::query()->count()];

    $this->seed(FormaStudioSeeder::class);

    expect([Service::query()->count(), Project::query()->count(), ServiceTranslation::query()->count(), ProjectTranslation::query()->count(), HomeSection::query()->count(), MenuItem::query()->count()])->toBe($counts);
});

test('the Forma Studio home lists the three projects with the URLs of their language', function () {
    $this->seed(FormaStudioSeeder::class);
    $base = rtrim((string) config('app.url'), '/');

    $urls = fn (string $locale): array => array_map(
        fn ($item) => $item->url,
        HomeSection::query()->where('locale', $locale)->where('type', HomeSectionType::Portfolio)->firstOrFail()->content->items,
    );

    expect($urls('pl'))->toBe([
        $base.'/projects/kamienica-na-piotrkowskiej',
        $base.'/projects/dom-nad-jeziorem',
        $base.'/projects/biuro-w-fabryce',
    ])->and($urls('en'))->toBe([
        $base.'/en/projects/piotrkowska-tenement',
        $base.'/en/projects/house-by-the-lake',
        $base.'/en/projects/factory-office',
    ]);
});

test('the Forma Studio menus link the lists with the prefix of the non-default language only', function () {
    $this->seed(FormaStudioSeeder::class);

    $urls = fn (string $location, string $locale): array => MenuItem::query()
        ->where('location', $location)->where('locale', $locale)->whereNotNull('url')->orderBy('position')->pluck('url')->all();
    $base = rtrim((string) config('app.url'), '/');

    expect($urls('header', 'pl'))->toBe([$base.'/services', $base.'/projects'])
        ->and($urls('header', 'en'))->toBe([$base.'/en/services', $base.'/en/projects'])
        ->and($urls('footer', 'en'))->toBe([$base.'/en/services', $base.'/en/projects']);
});

test('the Forma Studio seeder removes the earlier sample records and sets the site, home and header menu', function () {
    Service::factory()->create(['slug' => 'custom-furniture']);
    Project::factory()->create(['slug' => 'loft-na-poddaszu']);
    Service::factory()->create(['slug' => 'unrelated-service']);

    $this->seed(FormaStudioSeeder::class);

    expect(Service::query()->where('slug', 'custom-furniture')->exists())->toBeFalse()
        ->and(Project::query()->where('slug', 'loft-na-poddaszu')->exists())->toBeFalse()
        ->and(Service::query()->where('slug', 'unrelated-service')->exists())->toBeTrue()
        ->and(SiteSetting::query()->find(SiteSetting::SINGLETON_ID)->site_name)->toBe('Forma Studio');

    foreach (['pl', 'en'] as $locale) {
        $enabled = HomeSection::query()->where('locale', $locale)->where('enabled', true)->orderBy('position')->pluck('type')->all();

        expect($enabled)->toBe([HomeSectionType::Hero, HomeSectionType::Portfolio, HomeSectionType::Contact, HomeSectionType::Cta])
            ->and(MenuItem::query()->where('location', MenuLocation::Header)->where('locale', $locale)->whereNull('parent_id')->count())->toBe(3)
            ->and(MenuItem::query()->where('location', MenuLocation::Footer)->where('locale', $locale)->pluck('label')->filter()->all())->not->toContain('Terms of service');
    }
});

test('the Forma Studio seeder keeps an earlier sample record that was edited by hand', function () {
    $edited = Service::factory()->create(['slug' => 'interior-design']);
    $this->travel(1)->minute();
    $edited->update(['description' => 'Edited by hand']);

    $this->seed(FormaStudioSeeder::class);

    expect(Service::query()->where('slug', 'interior-design')->exists())->toBeTrue();
});

test('the Forma Studio seeder refuses to run outside the local and testing environments', function () {
    app()['env'] = 'production';

    // Run directly: db:seed itself already refuses to run in production.
    expect(fn () => app()->call([new FormaStudioSeeder, 'run']))->toThrow(RuntimeException::class)
        ->and(Service::query()->count())->toBe(0)
        ->and(MenuItem::query()->count())->toBe(0);
});
