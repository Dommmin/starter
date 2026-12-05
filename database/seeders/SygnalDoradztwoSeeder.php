<?php

namespace Database\Seeders;

use App\Actions\Import\ImportClientManifest;
use App\Actions\Settings\UpdateSiteSettings;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\FaqContentData;
use App\Data\Home\FeatureItemData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PortfolioItemData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\ContactFieldType;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\ContactForm;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Services\Navigation\PublicNavigation;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Content of the fictitious "Sygnał Doradztwo" demo (B2B consulting, Kraków;
 * Professional direction, PL default and EN). The catalog (three services,
 * four case studies, ten FAQ entries and the site name) comes from the client
 * package `packages/sygnal-doradztwo/client.yaml` through the regular
 * manifest importer, so the demo shows the real import path: a repeat run
 * skips unchanged records and keeps one that was edited by hand (the importer
 * stops on it, this seeder reports it and goes on). The package has no images
 * on purpose: the whole site is built without media. The seeder adds what the
 * package cannot carry: site settings, a `consultation` contact form, the home
 * page (hero, process, case studies, FAQ, contact, CTA) and the header and
 * footer menus. Synthetic text only; run on demand
 * (`db:seed --class=SygnalDoradztwoSeeder`), it is not part of DatabaseSeeder.
 * Idempotent. It turns the local database into this demo: the Forma Studio and
 * Pion Instalacje records are removed, the other FAQ entries are unpublished, the
 * menus of pl and en are replaced and the logo is cleared.
 */
class SygnalDoradztwoSeeder extends Seeder
{
    public const string MANIFEST = __DIR__.'/packages/sygnal-doradztwo/client.yaml';

    public const string SITE_NAME = 'Sygnał Doradztwo';

    public const string CONSULTATION_KEY = 'consultation';

    /**
     * Default public language of the demo; the menu and portfolio URLs depend
     * on it, so they do not follow the environment of the run.
     */
    public const string DEFAULT_LOCALE = 'pl';

    /**
     * Site and home copy per public language. `steps` is the process block.
     *
     * @var array<string, array<string, mixed>>
     */
    public const array COPY = [
        'pl' => [
            'tagline' => 'Doradztwo, które kończy się wdrożeniem',
            'footer' => 'Doradztwo operacyjne i strategiczne dla firm B2B z Krakowa. Wszystkie prawa zastrzeżone.',
            'seoTitle' => 'Doradztwo dla firm B2B w Krakowie',
            'seoDescription' => 'Audyt procesów, strategia wzrostu i wdrożenie zmian dla firm produkcyjnych i usługowych. Bezpłatna rozmowa diagnostyczna.',
            'eyebrow' => 'Doradztwo B2B z Krakowa',
            'title' => 'Zmiany w firmie, które dają się wdrożyć',
            'description' => 'Pomagamy firmom produkcyjnym i usługowym uporządkować procesy, ofertę i zespoły. Pracujemy etapami, ze stałą ceną i jasnym wynikiem każdego etapu.',
            'consultLabel' => 'Umów konsultację',
            'casesLabel' => 'Zobacz case studies',
            'processTitle' => 'Jak pracujemy',
            'processDescription' => 'Cztery etapy, każdy z własnym wynikiem i decyzją klienta, czy idziemy dalej.',
            'steps' => [
                ['title' => 'Rozmowa diagnostyczna', 'description' => 'Godzina rozmowy o celu, ograniczeniach i oczekiwanym wyniku. Bezpłatna.'],
                ['title' => 'Audyt i mapa', 'description' => 'Mapujemy procesy i rozmawiamy z zespołem. Dostajesz mapę problemów w kolejności wpływu.'],
                ['title' => 'Plan zmian', 'description' => 'Trzy do pięciu zmian z właścicielami, terminami i miarami sukcesu.'],
                ['title' => 'Wdrożenie i pomiar', 'description' => 'Warsztaty, pilotaż i kontrola wyniku. Odpowiedzialność przekazujemy managerom.'],
            ],
            'portfolioTitle' => 'Case studies',
            'portfolioDescription' => 'Cztery fikcyjne przykłady: problem, rozwiązanie i wynik.',
            'faqTitle' => 'Najczęstsze pytania',
            'faqDescription' => 'Krótkie odpowiedzi przed pierwszą rozmową.',
            'contactTitle' => 'Umów bezpłatną konsultację',
            'contactDescription' => 'Napisz, czego dotyczy zmiana. Odpowiemy w ciągu dwóch dni roboczych i zaproponujemy termin rozmowy.',
            'ctaTitle' => 'Zacznij od rozmowy',
            'ctaDescription' => 'Godzina rozmowy diagnostycznej nic nie kosztuje i niczego nie zobowiązuje.',
            'services' => 'Usługi',
            'projects' => 'Case studies',
            'contact' => 'Konsultacja',
        ],
        'en' => [
            'tagline' => 'Consulting that ends in implementation',
            'footer' => 'Operational and strategic consulting for B2B companies from Kraków. All rights reserved.',
            'seoTitle' => 'Consulting for B2B companies in Kraków',
            'seoDescription' => 'Process audit, growth strategy and change implementation for manufacturing and service companies. A free diagnostic conversation.',
            'eyebrow' => 'B2B consulting from Kraków',
            'title' => 'Changes in the company that can be implemented',
            'description' => 'We help manufacturing and service companies put their processes, offer and teams in order. We work in stages, at a fixed price and with a clear result of each stage.',
            'consultLabel' => 'Book a consultation',
            'casesLabel' => 'See the case studies',
            'processTitle' => 'How we work',
            'processDescription' => 'Four stages, each with its own result and the client’s decision whether to go on.',
            'steps' => [
                ['title' => 'Diagnostic conversation', 'description' => 'An hour on the goal, the constraints and the expected result. Free.'],
                ['title' => 'Audit and map', 'description' => 'We map the processes and talk to the team. You get a map of problems in order of impact.'],
                ['title' => 'Change plan', 'description' => 'Three to five changes with owners, dates and success measures.'],
                ['title' => 'Implementation and measurement', 'description' => 'Workshops, a pilot and a check of the result. We hand the responsibility to managers.'],
            ],
            'portfolioTitle' => 'Case studies',
            'portfolioDescription' => 'Four fictitious examples: the problem, the solution and the result.',
            'faqTitle' => 'Frequently asked questions',
            'faqDescription' => 'Short answers before the first conversation.',
            'contactTitle' => 'Book a free consultation',
            'contactDescription' => 'Tell us what the change is about. We reply within two working days and propose a date for the conversation.',
            'ctaTitle' => 'Start with a conversation',
            'ctaDescription' => 'An hour of diagnostic conversation costs nothing and commits you to nothing.',
            'services' => 'Services',
            'projects' => 'Case studies',
            'contact' => 'Consultation',
        ],
    ];

    public function run(UpdateSiteSettings $updateSiteSettings, PublicNavigation $navigation, ImportClientManifest $import): void
    {
        // It replaces menus and removes the other demos: a demo database only.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The Sygnał Doradztwo demo replaces menus and content; run it only in the local or testing environment.');
        }

        $original = config('localization');

        // The package is Polish with English translations whatever the
        // environment of the run says.
        config(['localization.public_default' => self::DEFAULT_LOCALE, 'localization.public_fallback' => self::DEFAULT_LOCALE, 'localization.public_locales' => ['pl', 'en']]);
        app()->forgetInstance(LocalizationConfig::class);

        try {
            $this->removeOtherDemos();
            $this->importPackage($import);
            $this->unpublishOtherFaqs();
            $this->seedConsultationForm();
            $this->seedSiteSettings($updateSiteSettings);
            $this->seedHomeSections();
            $this->seedMenus();
            $navigation->forget();
        } finally {
            config(['localization' => $original]);
            app()->forgetInstance(LocalizationConfig::class);
        }
    }

    /**
     * Applies the client package. An edited record stops the importer (and
     * rolls the run back): the seeder keeps that record and reports it.
     */
    private function importPackage(ImportClientManifest $import): void
    {
        try {
            $import->handle(self::MANIFEST, false);
        } catch (ValidationException $exception) {
            $this->command?->warn('Client package not applied, kept as edited: '.array_key_first($exception->errors()));
        }
    }

    /**
     * The FAQ section shows every published entry of the page language and
     * every entry without a language, so the generic starter questions would
     * appear next to the consulting ones. Entries outside the package are
     * unpublished (not deleted); the editor can publish them again.
     */
    private function unpublishOtherFaqs(): void
    {
        $managed = DB::table('client_import_items')->where('project', 'sygnal')->where('kind', 'faq')->pluck('target_id');

        Faq::query()->whereNotIn('id', $managed)->where('published', true)->update(['published' => false]);
    }

    /**
     * Removes the records of the Forma Studio and Pion Instalacje demos so
     * one database holds one demo.
     */
    private function removeOtherDemos(): void
    {
        Service::query()->whereIn('slug', [...array_column(FormaStudioSeeder::SERVICES, 'slug'), ...array_column(PionInstalacjeSeeder::SERVICES, 'slug')])->delete();
        Project::query()->whereIn('slug', [...array_column(FormaStudioSeeder::PROJECTS, 'slug'), ...array_column(PionInstalacjeSeeder::PROJECTS, 'slug')])->delete();
    }

    /**
     * The `consultation` form: topic and company size on top of name, e-mail
     * and message. Idempotent; an existing form is left as the administrator
     * changed it.
     */
    private function seedConsultationForm(): void
    {
        if (ContactForm::query()->where('key', self::CONSULTATION_KEY)->exists()) {
            return;
        }

        $form = ContactForm::query()->create([
            'key' => self::CONSULTATION_KEY,
            'title' => ['pl' => 'Umów konsultację', 'en' => 'Book a consultation', 'de' => 'Beratung vereinbaren'],
            'enabled' => true,
        ]);

        $form->fields()->create([
            'key' => 'topic',
            'type' => ContactFieldType::Select,
            'required' => true,
            'position' => 0,
            'label' => ['pl' => 'Temat', 'en' => 'Topic', 'de' => 'Thema'],
            'options' => [
                ['value' => 'audit', 'label' => ['pl' => 'Audyt procesów', 'en' => 'Process audit', 'de' => 'Prozessaudit']],
                ['value' => 'strategy', 'label' => ['pl' => 'Strategia wzrostu', 'en' => 'Growth strategy', 'de' => 'Wachstumsstrategie']],
                ['value' => 'implementation', 'label' => ['pl' => 'Wdrożenie zmian', 'en' => 'Change implementation', 'de' => 'Umsetzung von Änderungen']],
            ],
        ]);
        $form->fields()->create([
            'key' => 'company_size',
            'type' => ContactFieldType::Select,
            'required' => false,
            'position' => 1,
            'label' => ['pl' => 'Wielkość firmy', 'en' => 'Company size', 'de' => 'Unternehmensgröße'],
            'options' => [
                ['value' => 'under_50', 'label' => ['pl' => 'do 50 osób', 'en' => 'up to 50 people', 'de' => 'bis 50 Personen']],
                ['value' => '50_250', 'label' => ['pl' => '50–250 osób', 'en' => '50–250 people', 'de' => '50–250 Personen']],
                ['value' => 'over_250', 'label' => ['pl' => 'powyżej 250 osób', 'en' => 'over 250 people', 'de' => 'über 250 Personen']],
            ],
        ]);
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
                logoMediaId: null,
                ogImageMediaId: null,
                contactEmail: 'kontakt@sygnal.example',
                contactPhone: '+48 12 555 03 60',
                addressLine: 'ul. Długa 41/3',
                postalCode: '31-147',
                city: 'Kraków',
                countryCode: 'PL',
                contactRecipientEmail: 'skrzynka@example.com',
                socialLinks: [
                    'linkedin' => 'https://www.linkedin.com/company/example',
                ],
                translations: $translations,
            ),
            User::query()->where('email', DemoContent::USER_EMAIL)->first(),
            $current?->updated_at?->toIso8601String(),
        );
    }

    /**
     * Hero (no image), process, case studies, FAQ, contact (consultation
     * form) and CTA enabled in that order; every other section off.
     */
    private function seedHomeSections(): void
    {
        $enabled = [HomeSectionType::Hero, HomeSectionType::Features, HomeSectionType::Portfolio, HomeSectionType::Faq, HomeSectionType::Contact, HomeSectionType::Cta];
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
                    primaryAction: new HomeActionData(label: $copy['consultLabel'], target: HomeLinkTarget::Contact),
                    secondaryAction: new HomeActionData(label: $copy['casesLabel'], target: HomeLinkTarget::Portfolio),
                ),
                HomeSectionType::Features->value => new FeaturesContentData(
                    items: array_map(
                        fn (array $step): FeatureItemData => new FeatureItemData(title: $step['title'], description: $step['description']),
                        $copy['steps'],
                    ),
                    title: $copy['processTitle'],
                    description: $copy['processDescription'],
                ),
                HomeSectionType::Portfolio->value => new PortfolioContentData(
                    items: $this->portfolioItems($locale),
                    title: $copy['portfolioTitle'],
                    description: $copy['portfolioDescription'],
                ),
                HomeSectionType::Faq->value => new FaqContentData(
                    title: $copy['faqTitle'],
                    description: $copy['faqDescription'],
                ),
                HomeSectionType::Contact->value => new ContactContentData(
                    title: $copy['contactTitle'],
                    description: $copy['contactDescription'],
                    formKey: self::CONSULTATION_KEY,
                ),
                HomeSectionType::Cta->value => new CtaContentData(
                    title: $copy['ctaTitle'],
                    description: $copy['ctaDescription'],
                    primaryAction: new HomeActionData(label: $copy['consultLabel'], target: HomeLinkTarget::Contact),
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
     * The case studies as portfolio tiles of one language, built from the
     * package: the first service as the category, the outcome as the
     * description (prefixed with the result label) and the absolute URL of the case study page. No images.
     *
     * @return list<PortfolioItemData>
     */
    private function portfolioItems(string $locale): array
    {
        /** @var array{services: list<array<string, mixed>>, projects: list<array<string, mixed>>} $package */
        $package = Yaml::parseFile(self::MANIFEST);
        $base = rtrim((string) config('app.url'), '/');
        $prefix = $locale === self::DEFAULT_LOCALE ? '' : '/'.$locale;

        $serviceNames = [];
        foreach ($package['services'] as $service) {
            $serviceNames[$service['key']] = $locale === self::DEFAULT_LOCALE ? $service['name'] : $service['translations'][$locale]['name'];
        }

        return array_map(function (array $project) use ($locale, $base, $prefix, $serviceNames): PortfolioItemData {
            $text = $locale === self::DEFAULT_LOCALE ? $project : $project['translations'][$locale];
            $slug = $locale === self::DEFAULT_LOCALE ? ($project['slug'] ?? $project['key']) : $text['slug'];

            return new PortfolioItemData(
                title: $text['name'],
                category: $serviceNames[$project['services'][0]],
                description: ($locale === self::DEFAULT_LOCALE ? 'Wynik: ' : 'Result: ').$text['outcome'],
                imageId: null,
                url: $base.$prefix.'/projects/'.$slug,
            );
        }, $package['projects']);
    }

    /**
     * Replaces the header and footer menus of both languages with services,
     * case studies and the consultation anchor (the footer also keeps the
     * privacy policy page when it exists). The menu has no item type for the
     * service and project lists, so they are external links built from APP_URL.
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
}
