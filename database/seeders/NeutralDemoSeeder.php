<?php

namespace Database\Seeders;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionAnchor;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Service;
use App\Services\Navigation\PublicNavigation;
use Illuminate\Database\Seeder;
use Spatie\LaravelData\Data;

/**
 * Neutral demo set in English (default language) and Polish: two services,
 * three projects (one draft, one without a Polish version), generated images
 * with variants made at once, a home page and menus that link the catalog.
 * Test data of the foundation, not an industry site.
 *
 * Idempotent: records are keyed by slug (catalog), locale + type (home
 * sections) and location + locale (menus); existing ones are kept as edited.
 */
class NeutralDemoSeeder extends Seeder
{
    /**
     * Languages the set has content in; the first one is the default language.
     *
     * @var list<string>
     */
    public const array LOCALES = ['en', 'pl'];

    /**
     * Keys of DemoMediaSeeder::ASSETS the set uses.
     *
     * @var list<string>
     */
    public const array IMAGES = ['office', 'workshop', 'wide'];

    public function run(): void
    {
        $this->catalog();
        $this->home();
        $this->menus();
    }

    /**
     * Images, services and projects. Also used by the browser E2E data,
     * which keeps its own home page and menus.
     */
    public function catalog(): void
    {
        (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), self::IMAGES, true);

        $consulting = $this->service('consulting', 1, [
            'en' => ['name' => 'Consulting', 'description' => 'We map how the work is done today and agree on what should change first.'],
            'pl' => ['name' => 'Doradztwo', 'slug' => 'doradztwo', 'description' => 'Ustalamy, jak praca wygląda dziś, i uzgadniamy, co zmienić w pierwszej kolejności.'],
        ]);
        $delivery = $this->service('implementation', 2, [
            'en' => ['name' => 'Implementation', 'description' => 'We deliver the agreed change in short stages, each one ready to use.'],
            'pl' => ['name' => 'Wdrożenia', 'slug' => 'wdrozenia', 'description' => 'Wprowadzamy uzgodnioną zmianę w krótkich etapach; każdy jest gotowy do użycia.'],
        ]);

        $this->project('riverside-office', 1, true, 'office', [$consulting, $delivery], [
            'en' => ['name' => 'Riverside office', 'body' => $this->body('A new office for forty people, planned and opened in ten weeks.', 'The open floor before the move')],
            'pl' => ['name' => 'Biuro nad rzeką', 'slug' => 'biuro-nad-rzeka', 'body' => $this->body('Nowe biuro dla czterdziestu osób, zaplanowane i otwarte w dziesięć tygodni.', 'Otwarta przestrzeń przed przeprowadzką')],
        ]);
        $this->project('workshop-series', 2, true, 'workshop', [$consulting], [
            'en' => [
                'name' => 'Workshop series',
                'problem' => 'Teams lost a day a week to unclear hand-overs.',
                'solution' => 'Six workshops, one per team, with a shared checklist at the end.',
                'outcome' => 'Hand-overs take an hour and nobody asks twice.',
            ],
        ]);
        $this->project('autumn-launch', 3, false, null, [$delivery], [
            'en' => ['name' => 'Autumn launch', 'problem' => 'Draft: the launch plan is still being agreed.'],
            'pl' => ['name' => 'Jesienne otwarcie', 'slug' => 'jesienne-otwarcie', 'problem' => 'Szkic: plan otwarcia jest jeszcze uzgadniany.'],
        ]);
    }

    /**
     * Content of the `portfolio` section: every project of the set, in
     * catalog order. The public page leaves out the draft and, in Polish,
     * the project without a Polish version.
     */
    public function portfolio(string $locale): PortfolioContentData
    {
        return new PortfolioContentData(
            title: $locale === 'pl' ? 'Wybrane realizacje' : 'Selected projects',
            projectIds: array_values(array_map(
                intval(...),
                Project::query()->whereIn('slug', ['riverside-office', 'workshop-series', 'autumn-launch'])->orderBy('position')->orderBy('id')->pluck('id')->all(),
            )),
        );
    }

    /**
     * Hero, portfolio, call to action and contact, enabled in this order.
     * Section types the set does not use are added disabled by DatabaseSeeder.
     */
    private function home(): void
    {
        foreach (self::LOCALES as $locale) {
            $polish = $locale === 'pl';

            /** @var list<array{0: HomeSectionType, 1: Data}> $sections */
            $sections = [
                [HomeSectionType::Hero, new HeroContentData(
                    title: $polish ? 'Porządkujemy pracę zespołów' : 'We put team work in order',
                    description: $polish
                        ? 'Przykładowa strona firmy usługowej: usługi, realizacje i kontakt w dwóch językach.'
                        : 'A sample service company site: services, projects and contact in two languages.',
                    primaryAction: new HomeActionData(label: $polish ? 'Zobacz realizacje' : 'See our projects', target: HomeLinkTarget::Projects),
                    secondaryAction: new HomeActionData(label: $polish ? 'Napisz do nas' : 'Write to us', target: HomeLinkTarget::Contact),
                    imageId: DemoMediaSeeder::assetId('wide'),
                )],
                [HomeSectionType::Portfolio, $this->portfolio($locale)],
                [HomeSectionType::Cta, new CtaContentData(
                    title: $polish ? 'Sprawdź, w czym możemy pomóc' : 'See what we can help with',
                    primaryAction: new HomeActionData(label: $polish ? 'Nasze usługi' : 'Our services', target: HomeLinkTarget::Services),
                )],
                [HomeSectionType::Contact, new ContactContentData(
                    title: $polish ? 'Porozmawiajmy' : 'Let us talk',
                )],
            ];

            foreach ($sections as $index => [$type, $content]) {
                HomeSection::query()->firstOrCreate(
                    ['locale' => $locale, 'type' => $type],
                    ['position' => $index + 1, 'enabled' => true, 'content' => $content],
                );
            }
        }
    }

    /**
     * Header and footer of both languages; a menu that already has an item
     * is left untouched (the same rule as NavigationMenuSeeder).
     */
    private function menus(): void
    {
        foreach (self::LOCALES as $locale) {
            $polish = $locale === 'pl';
            $catalog = [
                ['type' => MenuItemType::ServiceIndex, 'label' => $polish ? 'Usługi' : 'Services'],
                ['type' => MenuItemType::ProjectIndex, 'label' => $polish ? 'Realizacje' : 'Projects'],
            ];

            $this->menu(MenuLocation::Header, $locale, [
                ...$catalog,
                ['type' => MenuItemType::Anchor, 'anchor' => HomeSectionAnchor::Contact->value, 'label' => $polish ? 'Kontakt' : 'Contact'],
            ]);
            $this->menu(MenuLocation::Footer, $locale, $catalog);
        }

        app(PublicNavigation::class)->forget();
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function menu(MenuLocation $location, string $locale, array $items): void
    {
        if (MenuItem::query()->where('location', $location->value)->where('locale', $locale)->exists()) {
            return;
        }

        foreach ($items as $index => $attributes) {
            MenuItem::query()->create([...$attributes, 'location' => $location, 'locale' => $locale, 'position' => $index + 1]);
        }
    }

    /**
     * @param  array<string, array<string, string>>  $versions  Field values by language; `en` is the record itself.
     */
    private function service(string $slug, int $position, array $versions): Service
    {
        $service = Service::query()->firstOrCreate(['slug' => $slug], [...$versions['en'], 'published' => true]);

        if ($service->wasRecentlyCreated) {
            $service->forceFill(['position' => $position])->save();
        }

        foreach ($versions as $locale => $values) {
            if ($locale !== 'en') {
                $service->translations()->firstOrCreate(['locale' => $locale], $values);
            }
        }

        return $service;
    }

    /**
     * @param  list<Service>  $services
     * @param  array<string, array<string, mixed>>  $versions  Field values by language; `en` is the record itself.
     */
    private function project(string $slug, int $position, bool $published, ?string $cover, array $services, array $versions): void
    {
        $project = Project::query()->firstOrCreate(['slug' => $slug], [
            ...$versions['en'],
            'published' => $published,
            'cover_media_id' => $cover === null ? null : DemoMediaSeeder::assetId($cover),
        ]);

        if ($project->wasRecentlyCreated) {
            $project->forceFill(['position' => $position])->save();
            $project->services()->sync(array_map(fn (Service $service): int => $service->id, $services));
        }

        foreach ($versions as $locale => $values) {
            if ($locale !== 'en') {
                $project->translations()->firstOrCreate(['locale' => $locale], $values);
            }
        }
    }

    /**
     * A rich text body: one paragraph and two images of the set.
     *
     * @return array<string, mixed>
     */
    private function body(string $text, string $alt): array
    {
        $images = [];
        foreach (['office' => $alt, 'workshop' => ''] as $key => $imageAlt) {
            $id = DemoMediaSeeder::assetId($key);
            if ($id !== null) {
                $images[] = ['type' => 'image', 'attrs' => ['mediaId' => $id, 'alt' => $imageAlt]];
            }
        }

        return ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]],
            ...$images,
        ]];
    }
}
