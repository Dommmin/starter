# FORMA PR 5 — zestaw demo `forma` z treścią PL/EN

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [23 — brief FORMY](../../foundation/23-forma-brief.md). Kod nie był uruchamiany.

## Problem

Motyw `forma` istnieje, ale nie ma treści, która pokazuje go klientowi. Instalacja demo może dziś wybrać tylko zestaw `neutral`.

## Wynik końcowy

`DEMO_SEEDER=forma` daje kompletną stronę fikcyjnej pracowni wnętrz w PL i EN: strona główna, 4 usługi, 4 realizacje, „Studio”, „Kontakt”, menu, tożsamość i motyw. Do czasu dostarczenia zdjęć strona działa na planszach. Plik wrzucony do katalogu zestawu zastępuje planszę bez zmiany kodu.

## Czego NIE robić

- Nie zmieniaj tekstów, nazw ani kolejności. Treść jest częścią briefu. Literówkę zgłoś w raporcie.
- Nie dodawaj opinii klientów, liczb („300 projektów”), nagród, telefonu ani profili społecznościowych. Wymyślone dowody na stronie sprzedażowej to ryzyko; numer telefonu mógłby należeć do kogoś.
- Nie wypełniaj pól `problem`, `solution`, `outcome`. Układ szczegółu bierze treść z `body`.
- Nie zmieniaj klasy bazowej, motywu, komponentów ani modeli.
- Nie dodawaj zdjęć do repozytorium. Nie używaj fabryk ani Fakera.
- Nie ustawiaj `DEMO_SEEDER` w `.env`.
- Nie twórz osobnego pliku testu. Zestaw obejmuje `DemoSetsTest`.

## Zakazy wspólne

- Nie uruchamiaj `migrate:fresh`, `db:seed`, `demo:reset`, `make fresh` ani `make seed` na lokalnej bazie. Testy Pest używają SQLite, a `make e2e` własnej bazy `_e2e`.
- Nie edytuj `.env`. Nie twórz migracji. Nie dodawaj ani nie aktualizuj zależności.
- Nie edytuj (także tymczasowo) plików spoza tabeli „Pliki”. Nieśledzony `database/seeders/ArticleShowcaseSeeder.php` i nieśledzone pliki w `docs/` są cudze: nie dodawaj ich do indeksu.
- Git: bez `git add .`, `git add -A`, `git commit -a`, `stash`, `reset`, `rebase`, `--no-verify`, `LEFTHOOK=0`. Bez pushu i bez PR.
- TypeScript: bez `any`, `@ts-ignore`, `@ts-expect-error` i bez wyłączania reguł linta.
- Nie usuwaj i nie osłabiaj testów, nie podnoś budżetów (`bundle-budget.json`, `perf.spec.ts`), nie dodawaj `retries`, `waitForTimeout` ani `test.skip`.
- `resources/js/types/generated.d.ts` zmienia wyłącznie `make composer ARGS='types:generate'`.
- Komendy tylko przez `make`. Nie używaj hostowego PHP/Node ani gołego `docker compose run app`.

## Zależności

PR 3, PR 4 i PR 8 muszą być w `develop`.

```bash
git fetch origin
```

```bash
git switch -c feat/forma-demo-set origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś, którego PR brakuje.

```bash
grep -n "function locales\|function images\|function seedImages\|function imageId\|function service\|function project\|function page\|function homeSections\|function menu" database/seeders/Demo/DemoSetSeeder.php
```

Oczekiwane: 9 wyników.

```bash
grep -n "function doc\|function paragraph\|function heading\|function parameters\|function image" database/seeders/Demo/RichText.php
```

Oczekiwane: 5 wyników.

```bash
grep -n "return 'forma'" app/Themes/FormaTheme.php
```

```bash
grep -n "demoSetKeys" tests/Feature/DemoSetsTest.php
```

```bash
grep -n "public ?bool \$showLoginLink = null" app/Data/Settings/SiteSettingsInputData.php
```

```bash
grep -n "case Light" app/Enums/ThemePreference.php
```

```bash
grep -n "'privacy' =>" app/Support/Content/LegalPages.php
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `config/demo.php` | + klucz `forma` |
| `database/seeders/Demo/Forma/FormaDemoSeeder.php` | nowy: struktura strony |
| `database/seeders/Demo/Forma/FormaContent.php` | nowy: teksty usług i realizacji |
| `database/seeders/Demo/Forma/FormaImages.php` | nowy: lista zdjęć |

---

## Krok 1 — rejestracja, która uruchamia test

W `config/demo.php` dodaj import `Database\Seeders\Demo\Forma\FormaDemoSeeder` i wpis:

```php
        'forma' => FormaDemoSeeder::class,
```

```bash
make test ARGS='--filter=DemoSetsTest'
```

Oczekiwana czerwień: dwa przypadki z zestawem `forma` kończą się wyjątkiem `Unknown demo set [forma]`, bo klasa jeszcze nie istnieje. Przypadki `neutral` są zielone.

## Krok 2 — lista zdjęć

`database/seeders/Demo/Forma/FormaImages.php`. Rozmiary dotyczą plansz. Wymagania dla zdjęć są w briefie.

```php
<?php

namespace Database\Seeders\Demo\Forma;

/**
 * Photos of the Forma set: file name, size of the placeholder shown until the
 * photo is delivered, and alt text. Shot list: docs/foundation/23.
 */
final class FormaImages
{
    private const array LANDSCAPE = [960, 640];

    private const array PORTRAIT = [640, 800];

    private const array SQUARE = [640, 640];

    /**
     * Key => [number in the UUID, size, colour, alt in Polish, alt in English].
     *
     * @var array<string, array{0: int, 1: array{0: int, 1: int}, 2: string, 3: string, 4: string}>
     */
    private const array SHOTS = [
        'hero' => [1, self::LANDSCAPE, '3d4f47', 'Salon z przeszkloną ścianą i widokiem na las', 'Living room with a glazed wall facing the forest'],
        'forest-cover' => [2, self::LANDSCAPE, '52645b', 'Jadalnia z dębowym stołem przy oknie na ogród', 'Dining area with an oak table by the garden window'],
        'forest-a' => [3, self::PORTRAIT, '6d7d74', 'Schody z jasnego dębu z metalową balustradą', 'Pale oak staircase with a metal balustrade'],
        'forest-b' => [4, self::PORTRAIT, '85938b', 'Narożnik do czytania z fotelem i lampą', 'Reading corner with an armchair and a lamp'],
        'forest-c' => [5, self::LANDSCAPE, '44564d', 'Kuchnia z ciemnozieloną zabudową i kamiennym blatem', 'Kitchen with dark green cabinets and a stone worktop'],
        'tenement-cover' => [6, self::LANDSCAPE, '7a7468', 'Pokój dzienny w kamienicy z wysokimi oknami i sztukaterią', 'Tenement living room with tall windows and stucco'],
        'tenement-a' => [7, self::PORTRAIT, '948d80', 'Przejście między pokojami w amfiladzie', 'Doorways lined up between the rooms'],
        'tenement-b' => [8, self::PORTRAIT, 'a8a296', 'Odnowiony parkiet i próg z mosiądzu', 'Restored parquet with a brass threshold'],
        'tenement-c' => [9, self::LANDSCAPE, '69645a', 'Sypialnia z zabudową w kolorze ścian', 'Bedroom with wardrobes in the colour of the walls'],
        'mezzanine-cover' => [10, self::LANDSCAPE, '5b6670', 'Kawalerka z antresolą nad częścią kuchenną', 'Studio flat with a mezzanine above the kitchen'],
        'mezzanine-a' => [11, self::PORTRAIT, '74808b', 'Schody na antresolę z szufladami w stopniach', 'Stairs to the mezzanine with drawers in the steps'],
        'mezzanine-b' => [12, self::PORTRAIT, '8d98a2', 'Składany stół przy oknie', 'Folding table by the window'],
        'mezzanine-c' => [13, self::LANDSCAPE, '4a545d', 'Miejsce do spania na antresoli pod oknem dachowym', 'Sleeping area on the mezzanine under a skylight'],
        'ceramics-cover' => [14, self::LANDSCAPE, '8a7f74', 'Wnętrze sklepu z ceramiką z długim stołem ekspozycyjnym', 'Ceramics shop interior with a long display table'],
        'ceramics-a' => [15, self::PORTRAIT, 'a1968a', 'Półki z misami w świetle z witryny', 'Shelves of bowls in the light of the shop window'],
        'ceramics-b' => [16, self::PORTRAIT, 'b5aba0', 'Lada z forniru i lampa nad kasą', 'Veneer counter with a lamp above the till'],
        'ceramics-c' => [17, self::LANDSCAPE, '756b61', 'Stanowisko do pakowania na zapleczu sklepu', 'Packing table at the back of the shop'],
        'studio' => [18, self::LANDSCAPE, '596159', 'Stół w pracowni z próbkami drewna, kamienia i tkanin', 'Studio table with samples of wood, stone and fabric'],
        'team-lena' => [19, self::SQUARE, '66726b', 'Portret Leny Modrzyk', 'Portrait of Lena Modrzyk'],
        'team-igor' => [20, self::SQUARE, '727d77', 'Portret Igora Sadlika', 'Portrait of Igor Sadlik'],
        'team-hanna' => [21, self::SQUARE, '7e8983', 'Portret Hanny Wirskiej', 'Portrait of Hanna Wirska'],
    ];

    /**
     * @return array<string, array{uuid: string, file: string, width: int, height: int, color: string, alt: array<string, string>}>
     */
    public static function all(): array
    {
        $images = [];

        foreach (self::SHOTS as $key => [$number, $size, $color, $polish, $english]) {
            $images[$key] = [
                'uuid' => sprintf('f0000000-0000-4000-a000-%012d', $number),
                // The file is named after the key: `forest-cover.jpg`.
                'file' => "{$key}.jpg",
                'width' => $size[0],
                'height' => $size[1],
                'color' => $color,
                'alt' => ['pl' => $polish, 'en' => $english],
            ];
        }

        return $images;
    }
}
```

## Krok 3 — teksty

`database/seeders/Demo/Forma/FormaContent.php`:

```php
<?php

namespace Database\Seeders\Demo\Forma;

/**
 * Copy of the Forma set in Polish and English. The brand, the people and the
 * projects are made up.
 */
final class FormaContent
{
    /**
     * In catalog order.
     *
     * @var array<string, array<string, array{name: string, slug: string, description: string}>>
     */
    public const array SERVICES = [
        'design' => [
            'pl' => ['name' => 'Projekt wnętrza', 'slug' => 'projekt-wnetrza', 'description' => 'Układ, materiały, oświetlenie i rysunki dla wykonawców. Zaczynamy od tego, jak mieszkasz dziś, a kończymy na dokumentacji, z której da się budować bez domysłów.'],
            'en' => ['name' => 'Interior design', 'slug' => 'interior-design', 'description' => 'Layout, materials, lighting and drawings for the contractors. We start with how you live today and end with documents that can be built from without guessing.'],
        ],
        'supervision' => [
            'pl' => ['name' => 'Nadzór nad realizacją', 'slug' => 'nadzor-nad-realizacja', 'description' => 'Jesteśmy na budowie wtedy, gdy zapadają decyzje. Sprawdzamy wymiary, odbieramy etapy i odpowiadamy ekipie, zanim pytanie zatrzyma prace.'],
            'en' => ['name' => 'Site supervision', 'slug' => 'site-supervision', 'description' => 'We are on site when decisions are made. We check dimensions, sign off each stage and answer the crew before a question stops the work.'],
        ],
        'furniture' => [
            'pl' => ['name' => 'Meble na wymiar', 'slug' => 'meble-na-wymiar', 'description' => 'Rysujemy zabudowy i pojedyncze meble, a potem prowadzimy je przez stolarnię: od próbki forniru do montażu.'],
            'en' => ['name' => 'Bespoke furniture', 'slug' => 'bespoke-furniture', 'description' => 'We draw built-ins and single pieces, then see them through the joinery: from a veneer sample to fitting.'],
        ],
        'consultation' => [
            'pl' => ['name' => 'Konsultacja', 'slug' => 'konsultacja', 'description' => 'Dwugodzinne spotkanie nad rzutem mieszkania, także przed zakupem. Wychodzisz ze szkicem układu i listą rzeczy do sprawdzenia.'],
            'en' => ['name' => 'Consultation', 'slug' => 'consultation', 'description' => 'Two hours over the floor plan of your home, also before you buy it. You leave with a sketched layout and a list of things to check.'],
        ],
    ];

    /**
     * In catalog order; `images` is the prefix of the four photos.
     *
     * @var array<string, array{images: string, services: list<string>, versions: array<string, array{name: string, slug: string, lead: string, parameters: array<string, string>, sections: array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}}>}>
     */
    public const array PROJECTS = [
        'forest' => [
            'images' => 'forest',
            'services' => ['design', 'supervision', 'furniture'],
            'versions' => [
                'pl' => [
                    'name' => 'Dom pod lasem, 186 m²',
                    'slug' => 'dom-pod-lasem',
                    'lead' => 'Rodzina z dwójką dzieci chciała domu, w którym las jest częścią salonu. Przesunęliśmy kuchnię w głąb, a całą ścianę od ogrodu oddaliśmy światłu.',
                    'parameters' => ['Lokalizacja' => 'Okolice Krakowa', 'Powierzchnia' => '186 m²', 'Rok' => '2025', 'Zakres' => 'Projekt, nadzór, meble na wymiar'],
                    'sections' => [
                        ['Układ', 'Parter działa jak jedna przestrzeń z trzema miejscami: do gotowania, do jedzenia i do bycia razem. Dzieli je wysokość sufitu i materiał podłogi, nie ściany.'],
                        ['Materiały', 'Jasny dąb, kamień i jeden kolor: ciemna zieleń zabudowy kuchennej, dobrana do świerków za oknem w pochmurny dzień.'],
                    ],
                ],
                'en' => [
                    'name' => 'House by the forest, 186 m²',
                    'slug' => 'house-by-the-forest',
                    'lead' => 'A family of four wanted a home where the forest is part of the living room. We moved the kitchen deeper into the plan and gave the whole garden wall to daylight.',
                    'parameters' => ['Location' => 'Near Kraków', 'Floor area' => '186 m²', 'Year' => '2025', 'Scope' => 'Design, supervision, bespoke furniture'],
                    'sections' => [
                        ['Layout', 'The ground floor is one space with three places: to cook, to eat and to be together. Ceiling height and flooring separate them, not walls.'],
                        ['Materials', 'Pale oak, stone and a single colour: the dark green of the kitchen, matched to the spruces outside on an overcast day.'],
                    ],
                ],
            ],
        ],
        'tenement' => [
            'images' => 'tenement',
            'services' => ['design', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Mieszkanie w kamienicy, 94 m²',
                    'slug' => 'mieszkanie-w-kamienicy',
                    'lead' => 'Sto lat historii i trzy remonty, które ją zakryły. Zaczęliśmy od odkrywek, a dopiero potem od projektu.',
                    'parameters' => ['Lokalizacja' => 'Łódź', 'Powierzchnia' => '94 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, nadzór'],
                    'sections' => [
                        ['Co zostało', 'Parkiet, skrzydłowe drzwi i sztukateria w dwóch pokojach. Ubytki uzupełniliśmy tak, żeby było widać, co jest nowe.'],
                        ['Co doszło', 'Łazienka w miejscu dawnej spiżarni i szafy w kolorze ścian, które porządkują amfiladę zamiast z nią walczyć.'],
                    ],
                ],
                'en' => [
                    'name' => 'Tenement apartment, 94 m²',
                    'slug' => 'tenement-apartment',
                    'lead' => 'A hundred years of history and three renovations that covered it up. We started by uncovering it and only then began to draw.',
                    'parameters' => ['Location' => 'Łódź', 'Floor area' => '94 m²', 'Year' => '2024', 'Scope' => 'Design, supervision'],
                    'sections' => [
                        ['What stayed', 'The parquet, the double doors and the stucco in two rooms. We filled the gaps so that you can tell what is new.'],
                        ['What we added', 'A bathroom in the former pantry, and wardrobes in the colour of the walls that calm the row of rooms instead of fighting it.'],
                    ],
                ],
            ],
        ],
        'mezzanine' => [
            'images' => 'mezzanine',
            'services' => ['design', 'furniture'],
            'versions' => [
                'pl' => [
                    'name' => 'Kawalerka z antresolą, 38 m²',
                    'slug' => 'kawalerka-z-antresola',
                    'lead' => 'Jedno pomieszczenie, cztery metry wysokości i właścicielka, która pracuje w domu. Miejsce znaleźliśmy w górze.',
                    'parameters' => ['Lokalizacja' => 'Wrocław', 'Powierzchnia' => '38 m² i 9 m² antresoli', 'Rok' => '2025', 'Zakres' => 'Projekt, meble na wymiar'],
                    'sections' => [
                        ['Jeden mebel', 'Schody, szafa, półki i kuchnia to jedna zabudowa. Każdy stopień jest szufladą, a pod antresolą mieści się cała kuchnia.'],
                        ['Dzień i wieczór', 'Stół przy oknie jest biurkiem do siedemnastej. Potem się składa i robi miejsce dla gości.'],
                    ],
                ],
                'en' => [
                    'name' => 'Studio flat with a mezzanine, 38 m²',
                    'slug' => 'studio-flat-with-a-mezzanine',
                    'lead' => 'One room, four metres of height and an owner who works from home. We found the missing space above her head.',
                    'parameters' => ['Location' => 'Wrocław', 'Floor area' => '38 m² plus a 9 m² mezzanine', 'Year' => '2025', 'Scope' => 'Design, bespoke furniture'],
                    'sections' => [
                        ['One piece of furniture', 'Stairs, wardrobe, shelves and kitchen are a single built-in. Every step is a drawer and the whole kitchen fits under the mezzanine.'],
                        ['Day and evening', 'The table by the window is a desk until five. Then it folds away and makes room for guests.'],
                    ],
                ],
            ],
        ],
        'ceramics' => [
            'images' => 'ceramics',
            'services' => ['design', 'furniture', 'supervision'],
            'versions' => [
                'pl' => [
                    'name' => 'Sklep z ceramiką, 62 m²',
                    'slug' => 'sklep-z-ceramika',
                    'lead' => 'Właściciele chcieli, żeby klienci brali naczynia do ręki. Zamiast gablot zaprojektowaliśmy jeden długi stół.',
                    'parameters' => ['Lokalizacja' => 'Poznań', 'Powierzchnia' => '62 m²', 'Rok' => '2024', 'Zakres' => 'Projekt, meble na wymiar, nadzór'],
                    'sections' => [
                        ['Światło', 'Szkliwo widać dopiero z boku, dlatego lampy wiszą nisko, a witryna pozostaje pusta. Popołudniowe słońce robi resztę.'],
                        ['Zaplecze', 'Stanowisko do pakowania ma tę samą wysokość co stół w sklepie. Naczynie jedzie po blacie, nikt go nie podnosi.'],
                    ],
                ],
                'en' => [
                    'name' => 'Ceramics shop, 62 m²',
                    'slug' => 'ceramics-shop',
                    'lead' => 'The owners wanted customers to pick the pieces up. Instead of display cases we designed one long table.',
                    'parameters' => ['Location' => 'Poznań', 'Floor area' => '62 m²', 'Year' => '2024', 'Scope' => 'Design, bespoke furniture, supervision'],
                    'sections' => [
                        ['Light', 'Glaze shows only from the side, so the lamps hang low and the shop window stays empty. The afternoon sun does the rest.'],
                        ['Back of house', 'The packing table is level with the one in the shop. A bowl slides along the top and nobody has to lift it.'],
                    ],
                ],
            ],
        ],
    ];
}
```

## Krok 4 — seeder

`database/seeders/Demo/Forma/FormaDemoSeeder.php`:

```php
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
                    'seo_description' => $copy['lead'],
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
```

## Krok 5 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make test ARGS='--filter=DemoSetsTest'
```

Oczekiwane: wszystkie przypadki zielone, w tym oba z zestawem `forma`.

```bash
make check
```

Commit:

```
feat(demo): add the forma interior studio demo set
```

W opisie PR podaj ustawienia instalacji: `APP_DEMO=true`, `DEMO_SEEDER=forma`, `APP_PUBLIC_LOCALES=pl,en`, `APP_PUBLIC_DEFAULT=pl`, `APP_PUBLIC_FALLBACK=pl`.

## Kryteria akceptacji

- [ ] 4 usługi, 4 realizacje, strony „Studio” i „Kontakt”, 21 obrazów z wariantami, obie wersje językowe kompletne.
- [ ] `DemoSetsTest` nie znajduje martwego linku i drugi zasiew nic nie dodaje.
- [ ] Strona ma nazwę FORMA i motyw `forma`; stopka mówi, że strona jest demonstracyjna.
- [ ] Nazwa „forma” poza seederem, motywem i konfiguracją zestawu nie występuje w kodzie aplikacji.

## Ograniczenia tego planu

- Nagłówek nie ma linku logowania (decyzja D6). Do panelu demo wchodzi się bezpośrednio przez `/login`; ten adres trzeba podać klientowi.
- Plansze nie pozwalają ocenić wyglądu. Odbiór wizualny wymaga zdjęć (PR 7).
- Parametry realizacji to tabela w treści, więc nie pokażą się na kafelkach listy. Dlatego metraż jest w nazwie.
- Szczegół realizacji i usługi pokazuje datę „Zaktualizowano”, czyli datę ostatniego resetu dema.
- „Umów rozmowę” na stronie głównej przewija do formularza. W publicznym demo wysyłka jest zablokowana.

## Warunki zatrzymania

- krok 0 nie znajduje którejś nazwy;
- test wymaga zmiany klasy bazowej, kontrolera albo komponentu;
- slug `studio`, `kontakt` albo `contact` koliduje z istniejącą trasą (strona daje inną treść albo 404);
- ten sam test jest czerwony po dwóch próbach.

## Format raportu końcowego

1. Lista zmienionych plików i SHA commita.
2. Wynik kroku 0 (każda nazwa: znaleziona albo inna i jaka).
3. Dla każdego nowego testu: rzeczywisty komunikat czerwieni przed kodem i wynik po kodzie.
4. Każda uruchomiona komenda z rzeczywistym wynikiem (liczba testów, kod wyjścia).
5. Komendy nieuruchomione i powód. Brak uruchomienia to nie PASS.
6. Odstępstwa od planu i rzeczy zauważone poza zakresem (bez naprawiania).

## Prompt dla wykonawcy

```text
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr5-demo-set-plan.md w repozytorium starter. Wymaga scalonych PR 3, PR 4 i PR 8.
Najważniejsze:
1. Gałąź feat/forma-demo-set od origin/develop; krok 0 sprawdza wcześniejsze PR-y.
2. Najpierw wpis w config/demo.php: test ma być czerwony z komunikatem Unknown demo set [forma].
3. Teksty przepisz co do znaku. Bez opinii klientów, liczb, telefonu i profili społecznościowych.
4. Nie twórz nowego pliku testu; zestaw obejmuje DemoSetsTest.
5. Pola problem, solution, outcome zostają puste.
6. Nie uruchamiaj db:seed ani demo:reset lokalnie i nie ustawiaj DEMO_SEEDER w .env.
7. Nie zmieniaj klasy bazowej ani komponentów; taka potrzeba = stop i raport.
Jeden commit: feat(demo): add the forma interior studio demo set
Bez pushu i PR. Na końcu raport w formacie z planu.
```
