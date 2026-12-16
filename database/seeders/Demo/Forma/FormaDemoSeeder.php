<?php

namespace Database\Seeders\Demo\Forma;

use App\Actions\Settings\UpdateSiteSettings;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\FeatureItemData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\TeamContentData;
use App\Data\Home\TeamMemberData;
use App\Data\Settings\SiteSettingsInputData;
use App\Data\Settings\SiteSettingTranslationInputData;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Enums\ThemePreference;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Services\Navigation\PublicNavigation;
use App\Support\Content\LegalPages;
use Database\Seeders\Demo\DemoSetSeeder;
use Database\Seeders\Demo\RichText;
use Database\Seeders\DemoContent;

/**
 * Forma: a made-up interior design studio. Structure and copy follow
 * docs/foundation/23.
 */
final class FormaDemoSeeder extends DemoSetSeeder
{
    protected function locales(): array
    {
        return ['pl', 'en'];
    }

    protected function images(): array
    {
        return FormaImages::all();
    }

    public function run(): void
    {
        $this->seedImages('forma');
        $this->identity();

        $projectIds = $this->catalog();
        $contact = $this->contactPage();
        $studio = $this->studioPage($contact);

        $this->home($projectIds);
        $this->menus($studio, $contact);
    }

    private function identity(): void
    {
        $current = SiteSetting::query()->find(SiteSetting::SINGLETON_ID);

        if ($current?->contact_email !== null) {
            return;
        }

        $translations = [];
        foreach (app(LocalizationConfig::class)->getPublicLocales() as $locale) {
            $translations[$locale] = $locale === 'pl'
                ? new SiteSettingTranslationInputData(
                    tagline: 'Pracownia wnętrz',
                    footerText: 'Strona demonstracyjna. Pracownia, osoby i realizacje są fikcyjne.',
                    seoTitle: 'FORMA — pracownia wnętrz',
                    seoDescription: 'Projektujemy mieszkania, domy i małe lokale. Jeden zespół od pierwszego szkicu do odbioru.',
                )
                : new SiteSettingTranslationInputData(
                    tagline: 'Interior studio',
                    footerText: 'Demonstration site. The studio, the people and the projects are made up.',
                    seoTitle: 'FORMA — interior studio',
                    seoDescription: 'We design apartments, houses and small shops. One team from the first sketch to handover.',
                );
        }

        app(UpdateSiteSettings::class)->handle(
            new SiteSettingsInputData(
                siteName: 'FORMA',
                logoMediaId: null,
                ogImageMediaId: $this->imageId('hero'),
                contactEmail: 'studio@example.com',
                contactPhone: null,
                addressLine: 'ul. Przykładowa 8',
                postalCode: '00-000',
                city: 'Kraków',
                countryCode: 'PL',
                contactRecipientEmail: 'studio@example.com',
                socialLinks: [],
                translations: $translations,
                theme: 'forma',
                defaultTheme: ThemePreference::Light,
                // The panel of a public demo saves nothing, so the set decides.
                showLoginLink: false,
            ),
            User::query()->where('email', DemoContent::USER_EMAIL)->first(),
            $current?->updated_at?->toIso8601String(),
        );
    }

    /**
     * @return list<int> Ids of the projects in catalog order.
     */
    private function catalog(): array
    {
        $services = [];
        foreach (FormaContent::SERVICES as $key => $versions) {
            $services[$key] = $this->service(count($services) + 1, $versions);
        }

        $ids = [];
        foreach (FormaContent::PROJECTS as $project) {
            $versions = [];
            foreach ($project['versions'] as $locale => $copy) {
                $versions[$locale] = [
                    'name' => $copy['name'],
                    'slug' => $copy['slug'],
                    'body' => $this->body($project['images'], $locale, $copy),
                ];
            }

            $record = $this->project(
                count($ids) + 1,
                $versions,
                array_map(fn (string $key) => $services[$key], $project['services']),
                $this->imageId("{$project['images']}-cover"),
            );

            if ($record instanceof Project) {
                $ids[] = $record->id;
            }
        }

        return $ids;
    }

    /**
     * Lead, parameters, then two short chapters between three photos.
     *
     * @param  array{lead: string, parameters: array<string, string>, sections: array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}}  $copy
     * @return array<string, mixed>
     */
    private function body(string $images, string $locale, array $copy): array
    {
        [$first, $second] = $copy['sections'];

        return RichText::doc(
            RichText::paragraph($copy['lead']),
            RichText::parameters($copy['parameters']),
            $this->photo("{$images}-a", $locale),
            RichText::heading($first[0]),
            RichText::paragraph($first[1]),
            $this->photo("{$images}-c", $locale),
            RichText::heading($second[0]),
            RichText::paragraph($second[1]),
            $this->photo("{$images}-b", $locale),
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function photo(string $key, string $locale): ?array
    {
        return RichText::image($this->imageId($key), $this->images()[$key]['alt'][$locale]);
    }

    private function contactPage(): Page
    {
        return $this->page([
            'pl' => [
                'title' => 'Kontakt',
                'slug' => 'kontakt',
                'description' => 'Napisz, co planujesz. Odpowiadamy w ciągu dwóch dni roboczych.',
                'sections' => [[HomeSectionType::Contact, new ContactContentData(
                    title: 'Opowiedz nam o swoim wnętrzu',
                    description: 'Wystarczy metraż, miejsce i kilka zdań o tym, co dziś przeszkadza. Rzut mieszkania przyda się później.',
                )]],
            ],
            'en' => [
                'title' => 'Contact',
                'slug' => 'contact',
                'description' => 'Tell us what you are planning. We reply within two working days.',
                'sections' => [[HomeSectionType::Contact, new ContactContentData(
                    title: 'Tell us about your space',
                    description: 'Floor area, place and a few sentences about what bothers you today are enough. The floor plan can come later.',
                )]],
            ],
        ]);
    }

    private function studioPage(Page $contact): Page
    {
        $photo = $this->imageId('studio');

        return $this->page([
            'pl' => [
                'title' => 'Studio',
                'slug' => 'studio',
                'description' => 'Trzy osoby, jeden stół i kilka projektów naraz. Poznaj pracownię FORMA.',
                'sections' => [
                    [HomeSectionType::Hero, new HeroContentData(
                        title: 'Trzy osoby, jeden stół',
                        description: 'Prowadzimy najwyżej pięć projektów jednocześnie. Osoba, z którą rozmawiasz na początku, odbiera z tobą mieszkanie na końcu.',
                        imageId: $photo,
                    )],
                    [HomeSectionType::Team, new TeamContentData(
                        items: [
                            new TeamMemberData(name: 'Lena Modrzyk', role: 'Architektka wnętrz', bio: 'Układa plany i pilnuje, żeby każde drzwi miały się gdzie otworzyć.', photoId: $this->imageId('team-lena')),
                            new TeamMemberData(name: 'Igor Sadlik', role: 'Nadzór i realizacja', bio: 'Jest na budowie przed ekipą. Zna ceny, terminy i wymówki.', photoId: $this->imageId('team-igor')),
                            new TeamMemberData(name: 'Hanna Wirska', role: 'Meble i materiały', bio: 'Rysuje zabudowy i wozi próbki do stolarni w trzech miastach.', photoId: $this->imageId('team-hanna')),
                        ],
                        title: 'Z kim pracujesz',
                    )],
                    [HomeSectionType::Cta, new CtaContentData(
                        title: 'Masz rzut mieszkania? Zacznijmy od niego',
                        primaryAction: new HomeActionData(label: 'Napisz do nas', target: HomeLinkTarget::Page, pageId: $contact->id),
                    )],
                ],
            ],
            'en' => [
                'title' => 'Studio',
                'slug' => 'studio',
                'description' => 'Three people, one table and a few projects at a time. Meet the FORMA studio.',
                'sections' => [
                    [HomeSectionType::Hero, new HeroContentData(
                        title: 'Three people, one table',
                        description: 'We run five projects at a time at most. The person you talk to first is the one who hands the finished home over to you.',
                        imageId: $photo,
                    )],
                    [HomeSectionType::Team, new TeamContentData(
                        items: [
                            new TeamMemberData(name: 'Lena Modrzyk', role: 'Interior architect', bio: 'Draws the layouts and makes sure every door has room to open.', photoId: $this->imageId('team-lena')),
                            new TeamMemberData(name: 'Igor Sadlik', role: 'Site supervision', bio: 'On site before the crew. Knows the prices, the dates and the excuses.', photoId: $this->imageId('team-igor')),
                            new TeamMemberData(name: 'Hanna Wirska', role: 'Furniture and materials', bio: 'Draws the built-ins and drives samples to joiners in three cities.', photoId: $this->imageId('team-hanna')),
                        ],
                        title: 'Who you work with',
                    )],
                    [HomeSectionType::Cta, new CtaContentData(
                        title: 'Have a floor plan? Let us start there',
                        primaryAction: new HomeActionData(label: 'Write to us', target: HomeLinkTarget::Page, pageId: $contact->id),
                    )],
                ],
            ],
        ]);
    }

    /**
     * @param  list<int>  $projectIds
     */
    private function home(array $projectIds): void
    {
        $this->homeSections('pl', [
            [HomeSectionType::Hero, new HeroContentData(
                title: 'Wnętrza, w których wiadomo, gdzie usiąść',
                description: 'Projektujemy mieszkania, domy i małe lokale. Jeden zespół od pierwszego szkicu do odbioru.',
                primaryAction: new HomeActionData(label: 'Umów rozmowę', target: HomeLinkTarget::Contact),
                secondaryAction: new HomeActionData(label: 'Zobacz realizacje', target: HomeLinkTarget::Projects),
                imageId: $this->imageId('hero'),
            )],
            [HomeSectionType::Portfolio, new PortfolioContentData(
                title: 'Ostatnie realizacje',
                description: 'Od kawalerki po dom. Każda zaczęła się od pytania, co dziś przeszkadza.',
                projectIds: $projectIds,
            )],
            [HomeSectionType::Features, new FeaturesContentData(
                items: [
                    new FeatureItemData(title: 'Rozmowa i pomiar', description: 'Przyjeżdżamy z miarką i pytaniami. Po tygodniu dostajesz zakres i cenę na piśmie.'),
                    new FeatureItemData(title: 'Układ', description: 'Dwa warianty rzutu i jedno spotkanie, na którym przesuwamy ściany na papierze, a nie na budowie.'),
                    new FeatureItemData(title: 'Materiały i rysunki', description: 'Próbki oglądasz w swoim świetle. Wykonawcy dostają komplet rysunków i listę zakupów.'),
                    new FeatureItemData(title: 'Budowa i odbiór', description: 'Nadzorujemy prace i odbieramy je razem z tobą. Listę poprawek zamykamy my.'),
                ],
                title: 'Od miarki do odbioru',
                description: 'Cztery etapy. Po każdym możesz się zatrzymać i zachować to, co już powstało.',
            )],
            [HomeSectionType::Contact, new ContactContentData(
                title: 'Opowiedz nam o swoim wnętrzu',
                description: 'Odpowiadamy w ciągu dwóch dni roboczych.',
            )],
        ]);

        $this->homeSections('en', [
            [HomeSectionType::Hero, new HeroContentData(
                title: 'Rooms that tell you where to sit',
                description: 'We design apartments, houses and small shops. One team from the first sketch to handover.',
                primaryAction: new HomeActionData(label: 'Book a call', target: HomeLinkTarget::Contact),
                secondaryAction: new HomeActionData(label: 'See our projects', target: HomeLinkTarget::Projects),
                imageId: $this->imageId('hero'),
            )],
            [HomeSectionType::Portfolio, new PortfolioContentData(
                title: 'Recent projects',
                description: 'From a studio flat to a house. Each began with the question of what gets in the way today.',
                projectIds: $projectIds,
            )],
            [HomeSectionType::Features, new FeaturesContentData(
                items: [
                    new FeatureItemData(title: 'Talk and measure', description: 'We come with a tape measure and questions. A week later you have the scope and the price in writing.'),
                    new FeatureItemData(title: 'Layout', description: 'Two versions of the plan and one meeting where we move walls on paper instead of on site.'),
                    new FeatureItemData(title: 'Materials and drawings', description: 'You see the samples in your own light. The contractors get a full set of drawings and a shopping list.'),
                    new FeatureItemData(title: 'Building and handover', description: 'We supervise the work and inspect it together with you. The list of fixes is ours to close.'),
                ],
                title: 'From tape measure to handover',
                description: 'Four stages. You can stop after any of them and keep what has been made so far.',
            )],
            [HomeSectionType::Contact, new ContactContentData(
                title: 'Tell us about your space',
                description: 'We reply within two working days.',
            )],
        ]);
    }

    private function menus(Page $studio, Page $contact): void
    {
        foreach ($this->locales() as $locale) {
            $polish = $locale === 'pl';
            $items = [
                ['type' => MenuItemType::ProjectIndex, 'label' => $polish ? 'Realizacje' : 'Projects'],
                ['type' => MenuItemType::ServiceIndex, 'label' => $polish ? 'Usługi' : 'Services'],
                ['type' => MenuItemType::Page, 'page_id' => $studio->id, 'label' => 'Studio'],
                ['type' => MenuItemType::Page, 'page_id' => $contact->id, 'label' => $polish ? 'Kontakt' : 'Contact'],
            ];
            $this->menu(MenuLocation::Header, $locale, $items);

            $privacy = PageTranslation::query()
                ->where('locale', $locale)
                ->where('slug', LegalPages::SLUGS['privacy'][$locale])
                ->value('page_id');

            if (is_int($privacy)) {
                $items[] = ['type' => MenuItemType::Page, 'page_id' => $privacy, 'label' => $polish ? 'Polityka prywatności' : 'Privacy policy'];
            }

            $this->menu(MenuLocation::Footer, $locale, $items);
        }

        app(PublicNavigation::class)->forget();
    }
}
