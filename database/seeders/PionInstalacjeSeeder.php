<?php

namespace Database\Seeders;

use App\Actions\Settings\UpdateSiteSettings;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\FeatureItemData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HeroStatData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PortfolioItemData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\ContactForm;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Navigation\PublicNavigation;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Content of the fictitious "Pion Instalacje" demo (plumbing, heating and
 * electrical contractor, Łódź; Industrial direction, PL default and EN):
 * three services and four documented projects with their own slugs per
 * language, a service-area block (the `features` section), a quote form
 * (`quote`, see ContactFormSeeder) in the contact section, the site name and
 * contact details, and the header and footer menus of both languages.
 * Synthetic text and placeholder images only; run on demand
 * (`db:seed --class=PionInstalacjeSeeder`), it is not part of DatabaseSeeder.
 * Idempotent: records are keyed by their default-language slug and rewritten,
 * translations by locale. It turns the local database into this demo: the
 * Forma Studio demo records (FormaStudioSeeder) are removed and the header and
 * footer menus of pl and en are replaced.
 */
class PionInstalacjeSeeder extends Seeder
{
    /**
     * @var list<array{slug: string, cover: string, pl: array{name: string, description: string}, en: array{slug: string, name: string, description: string}}>
     */
    public const array SERVICES = [
        [
            'slug' => 'instalacje-wodno-kanalizacyjne',
            'cover' => 'steel',
            'pl' => ['name' => 'Instalacje wodno-kanalizacyjne', 'description' => 'Rozprowadzenie wody i kanalizacji w domach i lokalach: od projektu przez montaż rur po próbę szczelności i odbiór.'],
            'en' => ['slug' => 'plumbing-installations', 'name' => 'Plumbing installations', 'description' => 'Water and drainage lines for houses and commercial units: from the design through pipework to the pressure test and hand-over.'],
        ],
        [
            'slug' => 'ogrzewanie-i-pompy-ciepla',
            'cover' => 'rust',
            'pl' => ['name' => 'Ogrzewanie i pompy ciepła', 'description' => 'Kotłownie, ogrzewanie podłogowe i pompy ciepła dobrane do rzeczywistego zapotrzebowania budynku, z uruchomieniem i szkoleniem użytkownika.'],
            'en' => ['slug' => 'heating-and-heat-pumps', 'name' => 'Heating and heat pumps', 'description' => 'Boiler rooms, underfloor heating and heat pumps sized to the real demand of the building, with commissioning and user training.'],
        ],
        [
            'slug' => 'instalacje-elektryczne',
            'cover' => 'graphite',
            'pl' => ['name' => 'Instalacje elektryczne', 'description' => 'Rozdzielnice, obwody i oświetlenie z pomiarami odbiorczymi oraz dokumentacją powykonawczą, także w modernizowanych budynkach.'],
            'en' => ['slug' => 'electrical-installations', 'name' => 'Electrical installations', 'description' => 'Switchboards, circuits and lighting with acceptance measurements and as-built documentation, also in refurbished buildings.'],
        ],
    ];

    /**
     * @var list<array{slug: string, cover: string, services: list<string>, pl: array{name: string, problem: string, solution: string, outcome: string}, en: array{slug: string, name: string, problem: string, solution: string, outcome: string}}>
     */
    public const array PROJECTS = [
        [
            'slug' => 'kotlownia-w-kamienicy-na-ksiezym-mlynie',
            'cover' => 'rust',
            'services' => ['ogrzewanie-i-pompy-ciepla', 'instalacje-wodno-kanalizacyjne'],
            'pl' => ['name' => 'Kotłownia w kamienicy na Księżym Młynie', 'problem' => 'Dwa piece węglowe w kamienicy z dwunastoma lokalami, z rosnącymi kosztami i uciążliwą obsługą.', 'solution' => 'Węzeł z kotłem gazowym kondensacyjnym, rozdział na lokale z podlicznikami ciepła i modernizacja pionów wody.', 'outcome' => 'Rozruch w trzy tygodnie bez wyłączenia ogrzewania w sezonie, a rozliczenia lokali według odczytów liczników.'],
            'en' => ['slug' => 'boiler-room-in-a-tenement', 'name' => 'Boiler room in a tenement house', 'problem' => 'Two coal furnaces in a twelve-flat tenement, with rising costs and a burdensome upkeep.', 'solution' => 'A condensing gas boiler, per-flat distribution with heat meters and refurbished water risers.', 'outcome' => 'Commissioned in three weeks with no heating outage in the season, and flats billed from meter readings.'],
        ],
        [
            'slug' => 'pompa-ciepla-w-domu-jednorodzinnym',
            'cover' => 'graphite',
            'services' => ['ogrzewanie-i-pompy-ciepla', 'instalacje-elektryczne'],
            'pl' => ['name' => 'Pompa ciepła w domu jednorodzinnym', 'problem' => 'Dom z lat 90. ogrzewany starym kotłem, z rachunkami za gaz przekraczającymi budżet rodziny.', 'solution' => 'Powietrzna pompa ciepła, ogrzewanie podłogowe na parterze, nowa rozdzielnica i pomiary odbiorcze.', 'outcome' => 'Instalacja gotowa w osiem dni roboczych, a udokumentowane parametry pracy trafiły do protokołu odbioru.'],
            'en' => ['slug' => 'heat-pump-in-a-family-house', 'name' => 'Heat pump in a family house', 'problem' => 'A 1990s house heated by an old boiler, with gas bills above the family budget.', 'solution' => 'An air-source heat pump, underfloor heating on the ground floor, a new switchboard and acceptance measurements.', 'outcome' => 'Installation ready in eight working days, with the documented operating parameters in the hand-over report.'],
        ],
        [
            'slug' => 'hala-magazynowa-pod-zgierzem',
            'cover' => 'steel',
            'services' => ['instalacje-elektryczne', 'instalacje-wodno-kanalizacyjne'],
            'pl' => ['name' => 'Hala magazynowa pod Zgierzem', 'problem' => 'Nowa hala 1200 m² oddawana w terminie najemcy, bez możliwości przesunięcia odbioru.', 'solution' => 'Prace elektryczne i sanitarne prowadzone równolegle w trzech strefach, ze stałym harmonogramem odbiorów częściowych.', 'outcome' => 'Odbiór końcowy w terminie najemcy, z kompletną dokumentacją powykonawczą i pomiarami.'],
            'en' => ['slug' => 'warehouse-near-zgierz', 'name' => 'Warehouse near Zgierz', 'problem' => 'A new 1,200 m² hall handed over on the tenant’s date, with no room to move the acceptance.', 'solution' => 'Electrical and sanitary works run in parallel in three zones, on a fixed schedule of partial acceptances.', 'outcome' => 'Final acceptance on the tenant’s date, with complete as-built documentation and measurements.'],
        ],
        [
            'slug' => 'lokal-uslugowy-na-pietrze-kamienicy',
            'cover' => 'graphite',
            'services' => ['instalacje-elektryczne', 'instalacje-wodno-kanalizacyjne'],
            'pl' => ['name' => 'Lokal usługowy w kamienicy', 'problem' => 'Gabinet kosmetyczny w starej kamienicy z nieszczelną instalacją wodną i przeciążonymi obwodami.', 'solution' => 'Nowe piony wody i kanalizacji, osobna rozdzielnica z obwodami dla sprzętu i pomiary odbiorcze.', 'outcome' => 'Prace w dwa weekendy, żeby nie zamykać lokalu na dłużej, a protokół pomiarów trafił do dokumentacji najmu.'],
            'en' => ['slug' => 'commercial-unit-in-a-tenement', 'name' => 'Commercial unit in a tenement', 'problem' => 'A beauty studio in an old tenement with a leaking water installation and overloaded circuits.', 'solution' => 'New water and drainage risers, a separate switchboard with circuits for the equipment, and acceptance measurements.', 'outcome' => 'Works over two weekends so the unit did not have to close for longer, and the measurement report went into the lease documentation.'],
        ],
    ];

    public const string SITE_NAME = 'Pion Instalacje';

    /**
     * Default public language of the demo (APP_PUBLIC_DEFAULT=pl); the menu
     * and portfolio URLs depend on it, so they do not follow the environment
     * of the run.
     */
    public const string DEFAULT_LOCALE = 'pl';

    /**
     * Site and home copy per public language. `areas` is the service-area
     * block: title and description of each area.
     *
     * @var array<string, array{tagline: string, footer: string, seoTitle: string, seoDescription: string, eyebrow: string, title: string, description: string, quoteLabel: string, portfolioLabel: string, scope: list<array{value: string, label: string}>, areaTitle: string, areaDescription: string, areas: list<array{title: string, description: string}>, portfolioTitle: string, portfolioDescription: string, contactTitle: string, contactDescription: string, ctaTitle: string, ctaDescription: string, services: string, projects: string, contact: string}>
     */
    public const array COPY = [
        'pl' => [
            'tagline' => 'Instalacje, które działają od pierwszego dnia',
            'footer' => 'Firma instalacyjna z Łodzi. Wszystkie prawa zastrzeżone.',
            'seoTitle' => 'Instalacje wodne, grzewcze i elektryczne w Łodzi',
            'seoDescription' => 'Wykonujemy instalacje wodno-kanalizacyjne, ogrzewanie z pompami ciepła i instalacje elektryczne w Łodzi i okolicach. Bezpłatna wycena.',
            'eyebrow' => 'Wykonawca z Łodzi',
            'title' => 'Woda, ciepło i prąd zrobione raz, a dobrze',
            'description' => 'Instalacje w domach, lokalach i halach. Podajemy cenę i termin przed startem, a odbiór kończymy pomiarami i dokumentacją. Zadzwoń: +48 42 555 02 40.',
            'quoteLabel' => 'Zapytaj o wycenę',
            'portfolioLabel' => 'Zobacz realizacje',
            'scope' => [
                ['value' => 'Woda', 'label' => 'instalacje wodno-kanalizacyjne'],
                ['value' => 'Ciepło', 'label' => 'kotłownie i pompy ciepła'],
                ['value' => 'Prąd', 'label' => 'rozdzielnice i pomiary'],
            ],
            'areaTitle' => 'Obszar działania',
            'areaDescription' => 'Dojeżdżamy do klientów w promieniu około 50 km od Łodzi. Poza nim wyceniamy dojazd osobno.',
            'areas' => [
                ['title' => 'Łódź', 'description' => 'Całe miasto, także kamienice w centrum i osiedla na Widzewie i Bałutach.'],
                ['title' => 'Zgierz, Pabianice, Aleksandrów', 'description' => 'Miasta wokół Łodzi, dojazd bez dopłaty do wyceny.'],
                ['title' => 'Powiaty łódzki wschodni i zgierski', 'description' => 'Domy jednorodzinne i hale. Termin wizji ustalamy w ciągu dwóch dni roboczych.'],
            ],
            'portfolioTitle' => 'Udokumentowane realizacje',
            'portfolioDescription' => 'Cztery zlecenia z zakresem, terminem i wynikiem odbioru.',
            'contactTitle' => 'Poproś o wycenę',
            'contactDescription' => 'Opisz zakres, budżet i termin. Odpowiemy w ciągu dwóch dni roboczych i umówimy wizję lokalną.',
            'ctaTitle' => 'Wycena bez zobowiązań',
            'ctaDescription' => 'Wizja lokalna i kosztorys są bezpłatne. Wiesz, ile zapłacisz, zanim zaczniemy.',
            'services' => 'Usługi',
            'projects' => 'Realizacje',
            'contact' => 'Wycena',
        ],
        'en' => [
            'tagline' => 'Installations that work from day one',
            'footer' => 'An installation contractor from Łódź. All rights reserved.',
            'seoTitle' => 'Plumbing, heating and electrical installations in Łódź',
            'seoDescription' => 'We build plumbing, heat pump heating and electrical installations in Łódź and the surrounding area. Free quote.',
            'eyebrow' => 'A contractor from Łódź',
            'title' => 'Water, heat and power done once, done right',
            'description' => 'Installations in houses, commercial units and halls. We state the price and the date before we start, and finish the hand-over with measurements and documentation. Call us: +48 42 555 02 40.',
            'quoteLabel' => 'Request a quote',
            'portfolioLabel' => 'See the projects',
            'scope' => [
                ['value' => 'Water', 'label' => 'plumbing and drainage'],
                ['value' => 'Heat', 'label' => 'boiler rooms and heat pumps'],
                ['value' => 'Power', 'label' => 'switchboards and measurements'],
            ],
            'areaTitle' => 'Service area',
            'areaDescription' => 'We travel to clients within about 50 km of Łódź. Beyond that, travel is quoted separately.',
            'areas' => [
                ['title' => 'Łódź', 'description' => 'The whole city, including tenement houses in the centre and the Widzew and Bałuty estates.'],
                ['title' => 'Zgierz, Pabianice, Aleksandrów', 'description' => 'Towns around Łódź, with travel included in the quote.'],
                ['title' => 'Łódź East and Zgierz counties', 'description' => 'Family houses and halls. We set the site visit within two working days.'],
            ],
            'portfolioTitle' => 'Documented projects',
            'portfolioDescription' => 'Four jobs with the scope, the date and the acceptance result.',
            'contactTitle' => 'Request a quote',
            'contactDescription' => 'Describe the scope, budget and deadline. We reply within two working days and arrange a site visit.',
            'ctaTitle' => 'A quote with no obligation',
            'ctaDescription' => 'The site visit and the cost estimate are free. You know what you pay before we start.',
            'services' => 'Services',
            'projects' => 'Projects',
            'contact' => 'Quote',
        ],
    ];

    public function run(UpdateSiteSettings $updateSiteSettings, PublicNavigation $navigation): void
    {
        // It replaces menus and removes the other demo: a demo database only.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The Pion Instalacje demo replaces menus and content; run it only in the local or testing environment.');
        }

        $this->call(ContactFormSeeder::class);
        $this->removeOtherDemo();

        $services = [];

        foreach (self::SERVICES as $definition) {
            $service = Service::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['pl']['name'],
                    'description' => $definition['pl']['description'],
                    'cover_media_id' => $this->coverId($definition['cover']),
                    'published' => true,
                ],
            );
            $service->translations()->updateOrCreate(['locale' => 'en'], [
                'name' => $definition['en']['name'],
                'description' => $definition['en']['description'],
                'slug' => $definition['en']['slug'],
            ]);
            $services[$definition['slug']] = $service;
        }

        foreach (self::PROJECTS as $definition) {
            $project = Project::query()->updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'name' => $definition['pl']['name'],
                    'problem' => $definition['pl']['problem'],
                    'solution' => $definition['pl']['solution'],
                    'outcome' => $definition['pl']['outcome'],
                    'cover_media_id' => $this->coverId($definition['cover']),
                    'published' => true,
                ],
            );
            $project->translations()->updateOrCreate(['locale' => 'en'], [
                'name' => $definition['en']['name'],
                'problem' => $definition['en']['problem'],
                'solution' => $definition['en']['solution'],
                'outcome' => $definition['en']['outcome'],
                'slug' => $definition['en']['slug'],
            ]);
            $project->services()->sync(
                array_map(fn (string $slug): int => $services[$slug]->id, $definition['services']),
            );
        }

        $this->seedSiteSettings($updateSiteSettings);
        $this->seedHomeSections();
        $this->seedMenus();
        $navigation->forget();
    }

    /**
     * Removes the records of the Forma Studio demo so one database holds one demo.
     */
    private function removeOtherDemo(): void
    {
        Service::query()->whereIn('slug', array_column(FormaStudioSeeder::SERVICES, 'slug'))->delete();
        Project::query()->whereIn('slug', array_column(FormaStudioSeeder::PROJECTS, 'slug'))->delete();
    }

    private function seedSiteSettings(UpdateSiteSettings $updateSiteSettings): void
    {
        $current = SiteSetting::query()->find(SiteSetting::SINGLETON_ID);

        $translations = [];
        foreach (self::COPY as $locale => $copy) {
            $translations[$locale] = new SiteSettingTranslationInputData(
                tagline: $copy['tagline'],
                footerText: $copy['footer'],
                seoTitle: $copy['seoTitle'],
                seoDescription: $copy['seoDescription'],
            );
        }

        $updateSiteSettings->handle(
            new SiteSettingsInputData(
                siteName: self::SITE_NAME,
                logoMediaId: $this->coverId('logo'),
                ogImageMediaId: $this->coverId('steel'),
                contactEmail: 'biuro@pioninstalacje.example',
                contactPhone: '+48 42 555 02 40',
                addressLine: 'ul. Kilińskiego 210',
                postalCode: '93-124',
                city: 'Łódź',
                countryCode: 'PL',
                contactRecipientEmail: 'skrzynka@example.com',
                socialLinks: [
                    'facebook' => 'https://www.facebook.com/example',
                ],
                translations: $translations,
            ),
            User::query()->where('email', DemoContent::USER_EMAIL)->first(),
            $current?->updated_at?->toIso8601String(),
        );
    }

    /**
     * Hero, service area, projects, contact (quote form) and CTA enabled in
     * that order; every other section off.
     */
    private function seedHomeSections(): void
    {
        $enabled = [HomeSectionType::Hero, HomeSectionType::Features, HomeSectionType::Portfolio, HomeSectionType::Contact, HomeSectionType::Cta];
        $disabled = array_values(array_filter(
            HomeSectionType::cases(),
            fn (HomeSectionType $type): bool => ! in_array($type, $enabled, true),
        ));

        foreach (self::COPY as $locale => $copy) {
            $content = [
                HomeSectionType::Hero->value => new HeroContentData(
                    title: $copy['title'],
                    eyebrow: $copy['eyebrow'],
                    description: $copy['description'],
                    primaryAction: new HomeActionData(label: $copy['quoteLabel'], target: HomeLinkTarget::Contact),
                    imageId: $this->coverId('steel'),
                    secondaryAction: new HomeActionData(label: $copy['portfolioLabel'], target: HomeLinkTarget::Portfolio),
                    stats: array_map(
                        fn (array $stat): HeroStatData => new HeroStatData(value: $stat['value'], label: $stat['label']),
                        $copy['scope'],
                    ),
                ),
                HomeSectionType::Features->value => new FeaturesContentData(
                    items: array_map(
                        fn (array $area): FeatureItemData => new FeatureItemData(title: $area['title'], description: $area['description']),
                        $copy['areas'],
                    ),
                    title: $copy['areaTitle'],
                    description: $copy['areaDescription'],
                ),
                HomeSectionType::Portfolio->value => new PortfolioContentData(
                    items: $this->portfolioItems($locale),
                    title: $copy['portfolioTitle'],
                    description: $copy['portfolioDescription'],
                ),
                HomeSectionType::Contact->value => new ContactContentData(
                    title: $copy['contactTitle'],
                    description: $copy['contactDescription'],
                    formKey: ContactForm::QUOTE_KEY,
                ),
                HomeSectionType::Cta->value => new CtaContentData(
                    title: $copy['ctaTitle'],
                    description: $copy['ctaDescription'],
                    primaryAction: new HomeActionData(label: $copy['quoteLabel'], target: HomeLinkTarget::Contact),
                ),
            ];

            foreach ($enabled as $index => $type) {
                HomeSection::query()->updateOrCreate(
                    ['locale' => $locale, 'type' => $type],
                    ['position' => $index + 1, 'enabled' => true, 'content' => $content[$type->value]],
                );
            }

            foreach ($disabled as $index => $type) {
                HomeSection::query()
                    ->where('locale', $locale)
                    ->where('type', $type)
                    ->update(['position' => count($enabled) + $index + 1, 'enabled' => false]);
            }
        }
    }

    /**
     * The projects as portfolio tiles of one language: the first service of
     * a project as the category, the problem as the description and the
     * absolute URL of the project page.
     *
     * @return list<PortfolioItemData>
     */
    private function portfolioItems(string $locale): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $prefix = $locale === self::DEFAULT_LOCALE ? '' : '/'.$locale;
        $lang = $locale === 'en' ? 'en' : 'pl';
        $serviceNames = [];
        foreach (self::SERVICES as $service) {
            $serviceNames[$service['slug']] = $service[$lang]['name'];
        }

        return array_map(fn (array $project): PortfolioItemData => new PortfolioItemData(
            title: $project[$lang]['name'],
            category: $serviceNames[$project['services'][0]],
            description: $project[$lang]['problem'],
            imageId: $this->coverId($project['cover']),
            url: $base.$prefix.'/projects/'.($lang === 'en' ? $project['en']['slug'] : $project['slug']),
        ), self::PROJECTS);
    }

    /**
     * Replaces the header and footer menus of both languages with services,
     * projects and the quote anchor (the footer also keeps the privacy policy
     * page when it exists). The menu has no item type for the service and
     * project lists, so they are external links built from APP_URL.
     */
    private function seedMenus(): void
    {
        $base = rtrim((string) config('app.url'), '/');
        $privacyPageId = NavigationMenuSeeder::privacyPolicyPageId();

        foreach (self::COPY as $locale => $copy) {
            $prefix = $locale === self::DEFAULT_LOCALE ? '' : '/'.$locale;
            $items = [
                ['type' => MenuItemType::External, 'label' => $copy['services'], 'url' => $base.$prefix.'/services'],
                ['type' => MenuItemType::External, 'label' => $copy['projects'], 'url' => $base.$prefix.'/projects'],
                ['type' => MenuItemType::Anchor, 'label' => $copy['contact'], 'anchor' => 'contact'],
            ];
            $footer = $items;

            if ($privacyPageId !== null && PageTranslation::query()->where('page_id', $privacyPageId)->where('locale', $locale)->exists()) {
                $footer[] = ['type' => MenuItemType::Page, 'page_id' => $privacyPageId];
            }

            $this->replaceMenu(MenuLocation::Header, $locale, $items);
            $this->replaceMenu(MenuLocation::Footer, $locale, $footer);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function replaceMenu(MenuLocation $location, string $locale, array $items): void
    {
        MenuItem::query()->where('location', $location)->where('locale', $locale)->delete();

        foreach ($items as $index => $item) {
            MenuItem::query()->create([
                ...$item,
                'location' => $location,
                'locale' => $locale,
                'parent_id' => null,
                'position' => $index + 1,
            ]);
        }
    }

    /**
     * The DAM demo asset used as the cover; null when DemoMediaSeeder did not run.
     */
    private function coverId(string $key): ?int
    {
        return MediaAsset::query()->where('uuid', DemoMediaSeeder::ASSETS[$key]['uuid'])->value('id');
    }
}
