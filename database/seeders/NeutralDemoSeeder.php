<?php

namespace Database\Seeders;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PricingContentData;
use App\Data\Home\PricingPlanData;
use App\Enums\ContactFieldType;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionAnchor;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Enums\PricingLayout;
use App\Models\Page;
use App\Models\Project;
use App\Models\Service;
use App\Services\Navigation\PublicNavigation;
use Database\Seeders\Demo\DemoSetSeeder;
use Database\Seeders\Demo\RichText;
use Spatie\LaravelData\Data;

/**
 * Neutral demo set in English (default language) and Polish: two services,
 * three projects (one draft, one without a Polish version), generated images
 * with variants made at once, a home page and menus that link the catalog.
 * Test data of the foundation, not an industry site.
 *
 * Idempotent, see DemoSetSeeder.
 */
class NeutralDemoSeeder extends DemoSetSeeder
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

    /** Key of the form the price list and the service pages lead to. */
    public const string ENQUIRY_FORM = 'enquiry';

    public function run(): void
    {
        $this->catalog();
        $this->enquiry();
        $this->home();
        $this->menus();
    }

    protected function locales(): array
    {
        return self::LOCALES;
    }

    /**
     * Images, services and projects. Also used by the browser E2E data,
     * which keeps its own home page and menus.
     */
    public function catalog(): void
    {
        (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), self::IMAGES, true);

        $consulting = $this->service(1, [
            'en' => ['slug' => 'consulting', 'name' => 'Consulting', 'description' => 'We map how the work is done today and agree on what should change first.'],
            'pl' => ['slug' => 'doradztwo', 'name' => 'Doradztwo', 'description' => 'Ustalamy, jak praca wygląda dziś, i uzgadniamy, co zmienić w pierwszej kolejności.'],
        ]);
        $delivery = $this->service(2, [
            'en' => ['slug' => 'implementation', 'name' => 'Implementation', 'description' => 'We deliver the agreed change in short stages, each one ready to use.'],
            'pl' => ['slug' => 'wdrozenia', 'name' => 'Wdrożenia', 'description' => 'Wprowadzamy uzgodnioną zmianę w krótkich etapach; każdy jest gotowy do użycia.'],
        ]);

        $this->project(1, [
            'en' => ['slug' => 'riverside-office', 'name' => 'Riverside office', 'body' => $this->body('A new office for forty people, planned and opened in ten weeks.', 'The open floor before the move')],
            'pl' => ['slug' => 'biuro-nad-rzeka', 'name' => 'Biuro nad rzeką', 'body' => $this->body('Nowe biuro dla czterdziestu osób, zaplanowane i otwarte w dziesięć tygodni.', 'Otwarta przestrzeń przed przeprowadzką')],
        ], [$consulting, $delivery], DemoMediaSeeder::assetId('office'));
        $this->project(2, [
            'en' => [
                'slug' => 'workshop-series',
                'name' => 'Workshop series',
                'problem' => 'Teams lost a day a week to unclear hand-overs.',
                'solution' => 'Six workshops, one per team, with a shared checklist at the end.',
                'outcome' => 'Hand-overs take an hour and nobody asks twice.',
            ],
        ], [$consulting], DemoMediaSeeder::assetId('workshop'));
        $this->project(3, [
            'en' => ['slug' => 'autumn-launch', 'name' => 'Autumn launch', 'problem' => 'Draft: the launch plan is still being agreed.'],
            'pl' => ['slug' => 'jesienne-otwarcie', 'name' => 'Jesienne otwarcie', 'problem' => 'Szkic: plan otwarcia jest jeszcze uzgadniany.'],
        ], [$delivery], published: false);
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
                Project::query()->whereIn('slug', ['riverside-office', 'biuro-nad-rzeka', 'workshop-series', 'autumn-launch', 'jesienne-otwarcie'])->orderBy('position')->orderBy('id')->pluck('id')->all(),
            )),
        );
    }

    /**
     * Price list and enquiry form of the set. Every plan of the list links
     * to the form with its service preselected, and the service page links
     * to the same form (its slug comes from `storefront/<theme>`).
     */
    public function enquiry(): void
    {
        $services = array_values(Service::query()
            ->whereIn('slug', ['consulting', 'doradztwo', 'implementation', 'wdrozenia'])
            ->with('translations')
            ->orderBy('position')->orderBy('id')->get()->all());

        $this->contactForm(self::ENQUIRY_FORM, ['en' => 'Ask about a service', 'pl' => 'Zapytaj o usługę'], [
            [
                'key' => 'service',
                'type' => ContactFieldType::Select,
                'required' => false,
                'label' => ['en' => 'Service', 'pl' => 'Usługa'],
                'options' => array_map(fn (Service $service): array => [
                    // The key the price list and the service page put in the fragment.
                    'value' => str_replace('-', '_', $service->slug),
                    'label' => [
                        'en' => $this->serviceName($service, 'en'),
                        'pl' => $this->serviceName($service, 'pl'),
                    ],
                ], $services),
            ],
        ]);

        $contact = $this->page([
            'en' => [
                'title' => 'Contact',
                'slug' => 'contact',
                'description' => 'Tell us what you need and we will come back to you.',
                'sections' => [
                    [HomeSectionType::Contact, new ContactContentData(title: 'Ask about a service', formKey: self::ENQUIRY_FORM)],
                ],
            ],
            'pl' => [
                'title' => 'Kontakt',
                'slug' => 'kontakt',
                'description' => 'Napisz, czego potrzebujesz, a wrócimy z odpowiedzią.',
                'sections' => [
                    [HomeSectionType::Contact, new ContactContentData(title: 'Zapytaj o usługę', formKey: self::ENQUIRY_FORM)],
                ],
            ],
        ]);

        $this->page([
            'en' => [
                'title' => 'Pricing',
                'slug' => 'pricing',
                'description' => 'Example prices of the two services of the set.',
                'sections' => [
                    [HomeSectionType::Pricing, new PricingContentData(
                        items: $this->plans('en', $services, $contact->id),
                        title: 'Prices',
                        description: 'Every price is an example; the final amount depends on the scope.',
                        layout: PricingLayout::List,
                    )],
                ],
            ],
            'pl' => [
                'title' => 'Cennik',
                'slug' => 'cennik',
                'description' => 'Przykładowe ceny dwóch usług zestawu.',
                'sections' => [
                    [HomeSectionType::Pricing, new PricingContentData(
                        items: $this->plans('pl', $services, $contact->id),
                        title: 'Ceny',
                        description: 'Każda cena jest przykładowa; ostateczna kwota zależy od zakresu.',
                        layout: PricingLayout::List,
                    )],
                ],
            ],
        ]);
    }

    /**
     * Name of the service in one language; the name of the record when the
     * language has no translation.
     */
    private function serviceName(Service $service, string $locale): string
    {
        $translation = $service->translation($locale);

        return $translation === null ? $service->name : $translation->name;
    }

    /**
     * @param  list<Service>  $services
     * @return list<PricingPlanData>
     */
    private function plans(string $locale, array $services, int $pageId): array
    {
        $polish = $locale === 'pl';
        $features = $polish
            ? [['Mapa obecnych procesów', 'Plan zmian w kolejności'], ['Praca w krótkich etapach', 'Gotowe do użycia po każdym etapie']]
            : [['A map of today’s processes', 'A plan of changes in order'], ['Work in short stages', 'Ready to use after every stage']];

        return array_map(
            fn (Service $service, int $index): PricingPlanData => new PricingPlanData(
                name: $this->serviceName($service, $locale),
                priceMinor: [120000, 480000][$index],
                priceFrom: true,
                period: $polish ? 'miesiąc' : 'month',
                features: $features[$index],
                action: new HomeActionData(
                    label: $polish ? 'Zapytaj o usługę' : 'Ask about a service',
                    target: HomeLinkTarget::Page,
                    pageId: $pageId,
                ),
                serviceId: $service->id,
            ),
            $services,
            array_keys($services),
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

            $this->homeSections($locale, $sections);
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
     * A rich text body: one paragraph and two images of the set.
     *
     * @return array<string, mixed>
     */
    private function body(string $text, string $alt): array
    {
        return RichText::doc(
            RichText::paragraph($text),
            RichText::image(DemoMediaSeeder::assetId('office'), $alt),
            RichText::image(DemoMediaSeeder::assetId('workshop'), ''),
        );
    }
}
