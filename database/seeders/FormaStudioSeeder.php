<?php

namespace Database\Seeders;

use App\Actions\Settings\UpdateSiteSettings;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PortfolioItemData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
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
 * Content of the fictitious "Forma Studio" demo (interior design, Łódź;
 * Editorial direction, PL default and EN): three services and three projects
 * with their own slugs per language, covers taken from the DAM demo assets
 * and every project linked to a service, plus the site name and contact
 * details, the home page (hero, projects, contact, CTA) and the header and footer menus
 * of both languages. Synthetic text and placeholder images only; run on demand
 * (`db:seed --class=FormaStudioSeeder`), it is not part of DatabaseSeeder.
 * Idempotent: records are keyed by their default-language slug and
 * rewritten, translations by locale. It turns the local database into the
 * demo: the earlier unedited sample services and projects (LEGACY_*) are removed and
 * the header and footer menus of pl and en are replaced.
 */
class FormaStudioSeeder extends Seeder
{
    /**
     * @var list<array{slug: string, cover: string, pl: array{name: string, description: string}, en: array{name: string, description: string, slug: string}}>
     */
    public const array SERVICES = [
        [
            'slug' => 'projektowanie-wnetrz',
            'cover' => 'office',
            'pl' => ['name' => 'Projektowanie wnętrz', 'description' => 'Koncepcja, układ funkcjonalny i dobór materiałów dla domów, mieszkań i biur, od pierwszej rozmowy do projektu wykonawczego.'],
            'en' => ['slug' => 'interior-design', 'name' => 'Interior design', 'description' => 'Concept, layout and materials for homes, flats and offices, from the first conversation to the construction drawings.'],
        ],
        [
            'slug' => 'nadzor-autorski',
            'cover' => 'wide',
            'pl' => ['name' => 'Nadzór autorski', 'description' => 'Pilnujemy, aby wykonawcy zbudowali dokładnie to, co zostało zaprojektowane: wizyty na budowie, odbiory i decyzje o zamiennikach.'],
            'en' => ['slug' => 'site-supervision', 'name' => 'Site supervision', 'description' => 'We make sure the builders deliver exactly what was designed: site visits, hand-overs and decisions on substitutes.'],
        ],
        [
            'slug' => 'meble-na-wymiar',
            'cover' => 'landscape',
            'pl' => ['name' => 'Meble na wymiar', 'description' => 'Zabudowy, stoły i regały rysowane pod konkretną przestrzeń i wykonywane przez sprawdzonych stolarzy z Łodzi.'],
            'en' => ['slug' => 'custom-furniture', 'name' => 'Custom furniture', 'description' => 'Built-ins, tables and shelving drawn for a specific space and made by trusted joiners from Łódź.'],
        ],
    ];

    /**
     * @var list<array{slug: string, cover: string, services: list<string>, pl: array{name: string, problem: string, solution: string, outcome: string}, en: array{slug: string, name: string, problem: string, solution: string, outcome: string}}>
     */
    public const array PROJECTS = [
        [
            'slug' => 'kamienica-na-piotrkowskiej',
            'cover' => 'office',
            'services' => ['projektowanie-wnetrz', 'nadzor-autorski'],
            'pl' => ['name' => 'Kamienica na Piotrkowskiej', 'problem' => 'Poniemieckie mieszkanie z ciemnym korytarzem i trzema ciasnymi pokojami, w których nikt nie chciał spędzać czasu.', 'solution' => 'Połączyliśmy korytarz z salonem, otworzyliśmy widok na podwórze i oparliśmy paletę na dębie i wapiennym tynku.', 'outcome' => 'Jasna przestrzeń dzienna o dwukrotnie większej powierzchni użytkowej, wykończona w sześć miesięcy.'],
            'en' => ['slug' => 'piotrkowska-tenement', 'name' => 'Piotrkowska tenement', 'problem' => 'A pre-war flat with a dark corridor and three cramped rooms nobody wanted to spend time in.', 'solution' => 'We merged the corridor with the living room, opened the view to the courtyard and built the palette on oak and lime plaster.', 'outcome' => 'A bright day area with twice the usable floor space, finished in six months.'],
        ],
        [
            'slug' => 'dom-nad-jeziorem',
            'cover' => 'landscape',
            'services' => ['projektowanie-wnetrz', 'meble-na-wymiar'],
            'pl' => ['name' => 'Dom nad jeziorem', 'problem' => 'Dom letniskowy, w którym przez większość roku było ciemno i zimno.', 'solution' => 'Nowe otwory w stronę wody, cieplejsza paleta dębu i wapna oraz zabudowy na wymiar zamiast luźnych mebli.', 'outcome' => 'Dom używany przez cały rok, z salonem zwróconym ku jezioru.'],
            'en' => ['slug' => 'house-by-the-lake', 'name' => 'House by the lake', 'problem' => 'A holiday house that was dark and cold for most of the year.', 'solution' => 'New openings toward the water, a warmer palette of oak and lime, and made-to-measure built-ins instead of loose furniture.', 'outcome' => 'A house used all year round, with the living room facing the lake.'],
        ],
        [
            'slug' => 'biuro-w-fabryce',
            'cover' => 'wide',
            'services' => ['projektowanie-wnetrz', 'nadzor-autorski', 'meble-na-wymiar'],
            'pl' => ['name' => 'Biuro w dawnej fabryce', 'problem' => 'Open space w pofabrycznej hali, w którym zespół nie mógł się skupić ani spokojnie rozmawiać.', 'solution' => 'Strefy cichej pracy i spotkań wydzielone półotwartymi ściankami z drewna, akustyczne sufity i oświetlenie warstwowe.', 'outcome' => 'Zespół 40 osób pracuje w hali bez ścian działowych, a hałas spadł o połowę według pomiaru wykonawcy.'],
            'en' => ['slug' => 'factory-office', 'name' => 'Office in a former factory', 'problem' => 'An open space in a factory hall where the team could neither focus nor talk quietly.', 'solution' => 'Quiet-work and meeting zones set off with semi-open timber partitions, acoustic ceilings and layered lighting.', 'outcome' => 'A team of 40 works in the hall without partition walls, and noise dropped by half according to the contractor’s measurement.'],
        ],
    ];

    /**
     * Default-language slugs of the earlier sample records removed by the seeder.
     *
     * @var list<string>
     */
    public const array LEGACY_SERVICE_SLUGS = ['custom-furniture', 'interior-design', 'renovation-supervision'];

    /**
     * @var list<string>
     */
    public const array LEGACY_PROJECT_SLUGS = ['loft-na-poddaszu'];

    public const string SITE_NAME = 'Forma Studio';

    /**
     * Default public language of the demo (APP_PUBLIC_DEFAULT=pl); the menu
     * URLs depend on it, so they do not follow the environment of the run.
     */
    public const string DEFAULT_LOCALE = 'pl';

    /**
     * Site and home copy per public language.
     *
     * @var array<string, array{tagline: string, footer: string, seoTitle: string, seoDescription: string, eyebrow: string, title: string, description: string, contactLabel: string, portfolioTitle: string, portfolioDescription: string, contactTitle: string, contactDescription: string, ctaTitle: string, ctaDescription: string, services: string, projects: string, contact: string}>
     */
    public const array COPY = [
        'pl' => [
            'tagline' => 'Wnętrza, które pracują na co dzień',
            'footer' => 'Pracownia architektury wnętrz z Łodzi. Wszystkie prawa zastrzeżone.',
            'seoTitle' => 'Architektura wnętrz w Łodzi',
            'seoDescription' => 'Projektujemy wnętrza domów, mieszkań i biur w Łodzi: od koncepcji, przez nadzór autorski, po meble na wymiar.',
            'eyebrow' => 'Pracownia z Łodzi',
            'title' => 'Wnętrza, w których chce się mieszkać i pracować',
            'description' => 'Projektujemy domy, mieszkania i biura. Prowadzimy projekt od pierwszej rozmowy po odbiór, a meble rysujemy pod konkretną przestrzeń.',
            'contactLabel' => 'Umów rozmowę',
            'portfolioTitle' => 'Wybrane realizacje',
            'portfolioDescription' => 'Trzy projekty, w których układ, światło i materiały zrobiły największą różnicę.',
            'contactTitle' => 'Napisz do nas',
            'contactDescription' => 'Opisz krótko wnętrze i termin. Odpowiemy w ciągu dwóch dni roboczych.',
            'ctaTitle' => 'Zacznijmy od rozmowy',
            'ctaDescription' => 'Pierwsze spotkanie jest bezpłatne. Omówimy zakres, budżet i harmonogram.',
            'services' => 'Usługi',
            'projects' => 'Realizacje',
            'contact' => 'Kontakt',
        ],
        'en' => [
            'tagline' => 'Interiors that work every day',
            'footer' => 'An interior design studio from Łódź. All rights reserved.',
            'seoTitle' => 'Interior design in Łódź',
            'seoDescription' => 'We design interiors for houses, flats and offices in Łódź: from the concept, through site supervision, to custom furniture.',
            'eyebrow' => 'A studio from Łódź',
            'title' => 'Interiors you want to live and work in',
            'description' => 'We design houses, flats and offices. We lead the project from the first conversation to hand-over, and draw furniture for a specific space.',
            'contactLabel' => 'Book a conversation',
            'portfolioTitle' => 'Selected projects',
            'portfolioDescription' => 'Three projects where layout, light and materials made the biggest difference.',
            'contactTitle' => 'Write to us',
            'contactDescription' => 'Describe the interior and the deadline. We reply within two business days.',
            'ctaTitle' => 'Let us start with a conversation',
            'ctaDescription' => 'The first meeting is free. We will go through the scope, budget and schedule.',
            'services' => 'Services',
            'projects' => 'Projects',
            'contact' => 'Contact',
        ],
    ];

    public function run(UpdateSiteSettings $updateSiteSettings, PublicNavigation $navigation): void
    {
        // It replaces menus and rewrites records by slug: a demo database only.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The Forma Studio demo replaces menus and content; run it only in the local or testing environment.');
        }

        $this->removeLegacyRecords();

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
     * Only sample records nobody has touched: one saved after its creation
     * (edited by hand) is kept.
     */
    private function removeLegacyRecords(): void
    {
        Service::query()->whereIn('slug', self::LEGACY_SERVICE_SLUGS)->whereColumn('updated_at', 'created_at')->delete();
        Project::query()->whereIn('slug', self::LEGACY_PROJECT_SLUGS)->whereColumn('updated_at', 'created_at')->delete();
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
                ogImageMediaId: $this->coverId('landscape'),
                contactEmail: 'kontakt@formastudio.example',
                contactPhone: '+48 42 555 01 20',
                addressLine: 'ul. Piotrkowska 104/7',
                postalCode: '90-926',
                city: 'Łódź',
                countryCode: 'PL',
                contactRecipientEmail: 'skrzynka@example.com',
                socialLinks: [
                    'instagram' => 'https://www.instagram.com/example',
                    'facebook' => 'https://www.facebook.com/example',
                ],
                translations: $translations,
            ),
            User::query()->where('email', DemoContent::USER_EMAIL)->first(),
            $current?->updated_at?->toIso8601String(),
        );
    }

    /**
     * Hero, projects, contact and CTA enabled in that order; every other section off.
     */
    private function seedHomeSections(): void
    {
        $enabled = [HomeSectionType::Hero, HomeSectionType::Portfolio, HomeSectionType::Contact, HomeSectionType::Cta];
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
                    primaryAction: new HomeActionData(label: $copy['contactLabel'], target: HomeLinkTarget::Contact),
                    imageId: $this->coverId('landscape'),
                ),
                HomeSectionType::Portfolio->value => new PortfolioContentData(
                    items: $this->portfolioItems($locale),
                    title: $copy['portfolioTitle'],
                    description: $copy['portfolioDescription'],
                ),
                HomeSectionType::Contact->value => new ContactContentData(
                    title: $copy['contactTitle'],
                    description: $copy['contactDescription'],
                ),
                HomeSectionType::Cta->value => new CtaContentData(
                    title: $copy['ctaTitle'],
                    description: $copy['ctaDescription'],
                    primaryAction: new HomeActionData(label: $copy['contactLabel'], target: HomeLinkTarget::Contact),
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
     * projects and contact (the footer also keeps the privacy policy page when
     * it exists). The menu has no item type for the service and project
     * lists, so they are external links built from APP_URL; the links
     * therefore follow the address the seeder ran with.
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
