# PR 8 — neutralny zestaw PL/EN i ścieżka E2E

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), wiersz PR 8 i akapit „Publikacja demo wymaga dodatkowo PR 7–8".

Kod w tym planie to wzorzec napisany na podstawie odczytu repozytorium **w stanie sprzed PR 1–7**. Nie był uruchamiany. Nazwy z PR 3–7 (przypadki enum, parametry konstruktorów) są wzięte z planów tych PR-ów — **krok 0 każe je potwierdzić w kodzie przed pisaniem**.

## Problem

Fundament z PR 1–7 nie ma ani jednego zestawu, który przechodzi przez wszystkie nowe mechanizmy naraz. Nie ma też testu przeglądarkowego ścieżki, od której zależy każda przyszła strona branżowa: strona główna → realizacja → usługa → kontakt, w dwóch językach.

## Wynik końcowy

- Zestaw `neutral` (klucz w `config/demo.php`): dwie usługi, trzy realizacje, PL i EN, różne slugi w językach, obrazy generowane, jedna realizacja w szkicu, jedna bez tłumaczenia.
- Zestaw używa wszystkiego, co dodały PR 3–7: cele list w menu i akcjach, portfolio z wybranych realizacji, treść realizacji ze zdjęciami bez pól problem/rozwiązanie/rezultat, powiązane usługi i kontakt z detalu, obrazy z wariantami od razu.
- Test Pest zasiewa zestaw i sprawdza publiczne strony w obu językach.
- Test Playwright przechodzi ścieżkę w EN i PL, w tej samej karcie, i sprawdza pierwszy HTML (treść, canonical, hreflang).

Zestaw jest celowo bezbarwny: to dane testowe fundamentu, nie projekt branżowy. Żadnej marki, żadnych zdjęć z zewnątrz.

## Czego NIE robić

- Żadnej migracji, żadnych zmian w modelach, kontrolerach, komponentach React i design systemie. Ten PR dodaje dane i testy.
- Nie zmieniaj `DatabaseSeeder`, `DemoMediaSeeder`, `HomeSectionSeeder`, `NavigationMenuSeeder`.
- Nie dodawaj plików graficznych do repozytorium. Obrazy pochodzą wyłącznie z `DemoMediaSeeder::ASSETS`.
- Nie używaj fabryk ani Fakera w seederze (demo działa bez zależności deweloperskich).
- W danych E2E **nie zmieniaj** sekcji hero, features, contact i CTA — istniejące scenariusze sprawdzają ich treść.
- Nie podnoś budżetów w `perf.spec.ts` i nie dodawaj `retries`, `waitForTimeout` ani `test.skip`.
- Nie ustawiaj `DEMO_SEEDER` w `.env`.

## Zależności

PR 3, 4, 5, 6 i 7 muszą być w `develop`.

```bash
git fetch origin
```

```bash
git switch -c feat/neutral-demo-set origin/develop
```

## Krok 0 — potwierdź nazwy z wcześniejszych PR-ów

Uruchom każdą komendę. Brak wyniku przy którejkolwiek → STOP, zgłoś, który PR nie jest scalony albo nazwał rzecz inaczej. Jeśli nazwa jest inna, użyj **nazwy z kodu** i wpisz różnicę do raportu.

```bash
grep -n "ServiceIndex\|ProjectIndex" app/Enums/MenuItemType.php
```

```bash
grep -n "case Services\|case Projects" app/Enums/HomeLinkTarget.php
```

```bash
grep -n "projectIds" app/Data/Home/PortfolioContentData.php
```

```bash
grep -n "'body'" app/Models/Project.php app/Models/ProjectTranslation.php
```

```bash
grep -n "contactUrl\|services" app/Data/Content/PublicProjectData.php
```

```bash
grep -n "'seeders'" config/demo.php && grep -n "sync" database/seeders/DemoMediaSeeder.php | head -3
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `database/seeders/NeutralDemoSeeder.php` | nowy |
| `config/demo.php` | + klucz `neutral` na liście |
| `app/Console/Commands/PrepareE2eCommand.php` | katalog zestawu i portfolio w danych E2E |
| `tests/Feature/NeutralDemoSeederTest.php` | nowy |
| `tests/e2e/demo-set.spec.ts` | nowy |

---

## Krok 1 — test Pest (najpierw)

```bash
make artisan ARGS='make:test --pest NeutralDemoSeederTest --no-interaction'
```

Treść `tests/Feature/NeutralDemoSeederTest.php`:

```php
<?php

use App\Enums\MenuItemType;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // Not Queue::fake(): it also swallows dispatchSync, so no variants would be made (found in PR 7).
    config(['queue.default' => 'null']);
    Notification::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    config(['demo.enabled' => true, 'demo.seeder' => 'neutral']);

    $this->seed(DatabaseSeeder::class);
});

test('the neutral set holds two services and three projects with a draft and a missing translation', function () {
    expect(Service::query()->count())->toBe(2)
        ->and(ServiceTranslation::query()->where('locale', 'pl')->count())->toBe(2)
        ->and(Project::query()->count())->toBe(3)
        ->and(Project::query()->where('published', false)->count())->toBe(1)
        ->and(ProjectTranslation::query()->where('locale', 'pl')->count())->toBe(2)
        ->and(MediaAsset::query()->whereNull('variants')->count())->toBe(0)
        ->and(Article::query()->count())->toBe(0);
});

test('seeding the neutral set again adds nothing', function () {
    $counts = fn (): array => [Service::query()->count(), Project::query()->count(), ProjectTranslation::query()->count(), MediaAsset::query()->count(), MenuItem::query()->count()];
    $before = $counts();

    $this->seed(DatabaseSeeder::class);

    expect($counts())->toBe($before);
});

test('the home page lists the published projects of the language with internal links', function () {
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('sections.0.type', 'hero')
        ->where('sections.1.type', 'portfolio')
        ->has('sections.1.content.items', 2)
        ->where('sections.1.content.items.0.title', 'Riverside office')
        ->where('sections.1.content.items.0.url', route('projects.show', ['slug' => 'riverside-office']))
        ->where('sections.1.content.items.0.external', false)
        ->where('sections.1.content.items.1.title', 'Workshop series'));

    // The draft is hidden everywhere; the project without a Polish version is hidden in Polish.
    $this->get('/pl')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('sections.1.content.items', 1)
        ->where('sections.1.content.items.0.title', 'Biuro nad rzeką')
        ->where('sections.1.content.items.0.url', url('/pl/projects/biuro-nad-rzeka')));
});

test('a project leads to its services and to the contact section in the page language', function () {
    $this->get('/projects/riverside-office')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', null)
        ->where('bodyHtml', fn (?string $html) => str_contains((string) $html, '<img'))
        ->has('services', 2)
        ->where('services.0', ['title' => 'Consulting', 'url' => route('services.show', ['slug' => 'consulting'])])
        ->where('contactUrl', route('home').'#contact'));

    $this->get('/pl/projects/biuro-nad-rzeka')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('services.0', ['title' => 'Doradztwo', 'url' => url('/pl/services/doradztwo')])
        ->where('contactUrl', url('/pl').'#contact'));

    $this->get('/services/consulting')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('contactUrl', route('home').'#contact'));
});

test('the draft and the missing translation are not public', function () {
    $this->get('/projects/autumn-launch')->assertNotFound();
    $this->get('/pl/projects/workshop-series')->assertNotFound();
    $this->get('/projects/workshop-series')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('summary', 'Teams lost a day a week to unclear hand-overs.'));
});

test('the header menu of both languages links the two catalog lists and the contact section', function () {
    foreach (['en', 'pl'] as $locale) {
        $types = MenuItem::query()->where('location', 'header')->where('locale', $locale)->orderBy('position')->pluck('type')
            ->map(fn ($type) => $type instanceof MenuItemType ? $type->value : $type)->all();

        expect($types)->toBe(['service_index', 'project_index', 'anchor']);
    }
});
```

Zanim uruchomisz, sprawdź i w razie różnicy popraw **test**:

- wartość lokalizacji nagłówka: `grep -n "case Header" app/Enums/MenuLocation.php` (test zakłada `'header'`);
- czy adres polskiej strony głównej to `/pl` (`grep -rn "get('/pl')" tests/Feature/Content/HomePageSectionsTest.php | head -1`).

```bash
make test ARGS='--filter=NeutralDemoSeederTest'
```

Oczekiwane: wszystkie CZERWONE z komunikatem `Unknown demo set [neutral]`.

---

## Krok 2 — seeder

Utwórz `database/seeders/NeutralDemoSeeder.php`. Poniżej pełna treść. Dostosuj wyłącznie nazwy, które w kroku 0 okazały się inne.

```php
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
```

Sprawdź przed uruchomieniem testów — każda różnica oznacza poprawkę w seederze, nie w aplikacji:

- przestrzenie nazw: `grep -rn "^namespace" app/Services/Navigation/PublicNavigation.php app/Enums/HomeSectionAnchor.php app/Enums/MenuLocation.php` (jeśli `PublicNavigation` leży gdzie indziej: `grep -rln "class PublicNavigation" app`);
- relacja `translations()` istnieje w `Service` i `Project` i ich modele tłumaczeń mają w `Fillable` pola użyte wyżej (`name`, `slug`, `description` / `problem`, `body`);
- kolumny `description` (usługa) nie mogą być `null` — każda wersja usługi ma opis;
- polska wersja realizacji bez `problem`/`solution`/`outcome` wymaga migracji z PR 6 (pola opcjonalne) — potwierdzone w kroku 0;
- obraz w treści: jeśli test „`bodyHtml` zawiera `<img`" jest czerwony, porównaj kształt węzła z `tests/Feature/Content/RichTextImageTest.php` i popraw metodę `body()`.

## Krok 3 — rejestracja

`config/demo.php`, lista `seeders` — zastąp komentarz-przykład wpisem:

```php
    'seeders' => [
        'neutral' => \Database\Seeders\NeutralDemoSeeder::class,
    ],
```

Jeśli Pint zamieni to na import `use` na górze pliku — zostaw wynik Pinta.

```bash
make test ARGS='--filter="NeutralDemoSeederTest|DemoSetTest|DatabaseSeederTest|DemoModeTest"'
```

Wszystkie zielone. `DemoSetTest` z PR 7 nadpisuje listę własnym zestawem testowym, więc nowy wpis go nie zmienia.

---

## Krok 4 — dane E2E

`app/Console/Commands/PrepareE2eCommand.php`. Baza E2E jest przebudowywana przed każdym uruchomieniem (`make e2e` robi `migrate:fresh` bez zasiewu), a komenda działa tylko w środowisku lokalnym i testowym.

1. Importy: `App\Enums\HomeSectionType`, `App\Models\HomeSection`, `Database\Seeders\NeutralDemoSeeder`.
2. W `handle()` **bezpośrednio przed** linią `$createdSections = $this->ensureHomeSections($ensureHomeSections);` dopisz:

```php
        $this->prepareCatalog();
```

3. Nowa metoda prywatna:

```php
    /**
     * The catalog journey (home → project → service → contact) uses the
     * neutral demo set: its services, projects and images, shown in the
     * portfolio section of the English and the Polish home page. The other
     * sections stay the landing ones the home journeys expect.
     */
    private function prepareCatalog(): void
    {
        $set = new NeutralDemoSeeder;
        $set->catalog();

        foreach (NeutralDemoSeeder::LOCALES as $locale) {
            HomeSection::query()->updateOrCreate(
                ['locale' => $locale, 'type' => HomeSectionType::Portfolio],
                ['position' => HomeSectionType::Portfolio->defaultPosition(), 'enabled' => true, 'content' => $set->portfolio($locale)],
            );
        }
    }
```

Kolejność ma znaczenie: sekcja portfolio musi powstać **przed** `ensureHomeSections`, które nie rusza istniejących sekcji.

Sprawdź, czy komenda ma test (`grep -rln "e2e-prepare\|PrepareE2eCommand" tests | head`). Jeśli tak — uruchom go; jeśli jest czerwony przez dyski, przygotuj w nim `Storage::fake` tak jak w `NeutralDemoSeederTest`. To jedyna dozwolona zmiana w istniejącym teście i trzeba ją opisać w PR.

---

## Krok 5 — scenariusz Playwright

Nowy plik `tests/e2e/demo-set.spec.ts`. Styl, importy i formatowanie weź z `tests/e2e/journeys.spec.ts`.

```ts
import { expect, test } from '@playwright/test';

/**
 * The path every industry site depends on: home → project → service →
 * contact, in the same tab, in both languages of the neutral demo set
 * (PrepareE2eCommand seeds its catalog and the portfolio section).
 */
const journeys = [
    {
        locale: 'en',
        home: '/',
        project: 'Riverside office',
        projectPath: '/projects/riverside-office',
        alternate: 'hreflang="pl"',
        service: 'Consulting',
        servicePath: '/services/consulting',
        contact: 'Talk to us about your project',
        contactUrl: /\/#contact$/,
        send: 'Send message',
    },
    {
        locale: 'pl',
        home: '/pl',
        project: 'Biuro nad rzeką',
        projectPath: '/pl/projects/biuro-nad-rzeka',
        alternate: 'hreflang="en"',
        service: 'Doradztwo',
        servicePath: '/pl/services/doradztwo',
        contact: 'Porozmawiaj z nami o swoim projekcie',
        contactUrl: /\/pl#contact$/,
        send: 'Wyślij wiadomość',
    },
];

test.describe('catalog journey of the neutral demo set', () => {
    for (const journey of journeys) {
        test(`${journey.locale}: home → project → service → contact in one tab`, async ({
            page,
            request,
        }) => {
            // First HTML, before any JavaScript runs.
            const homeHtml = await (await request.get(journey.home)).text();
            expect(homeHtml).toContain(journey.project);
            expect(homeHtml).toContain(`href="${journey.projectPath}"`);

            const projectResponse = await request.get(journey.projectPath);
            expect(projectResponse.status()).toBe(200);
            const projectHtml = await projectResponse.text();
            expect(projectHtml).toContain(journey.project);
            expect(projectHtml).toContain(journey.service);
            expect(projectHtml).toMatch(
                /<link rel="canonical" href="[^"]+"/,
            );
            expect(projectHtml).toContain(journey.alternate);
            expect(projectHtml).toMatch(/<meta name="description" content="[^"]+"/);

            await page.goto(journey.home);
            await expect(page.locator('html')).toHaveAttribute(
                'lang',
                journey.locale,
            );

            const projectLink = page
                .locator(`a[href$="${journey.projectPath}"]`)
                .first();
            await expect(projectLink).not.toHaveAttribute('target', '_blank');
            await projectLink.click();
            await expect(page).toHaveURL(new RegExp(`${journey.projectPath}$`));
            await expect(
                page.getByRole('heading', { level: 1, name: journey.project }),
            ).toBeVisible();

            await page
                .locator(`main a[href$="${journey.servicePath}"]`)
                .first()
                .click();
            await expect(page).toHaveURL(new RegExp(`${journey.servicePath}$`));
            await expect(
                page.getByRole('heading', { level: 1, name: journey.service }),
            ).toBeVisible();

            await page.getByRole('link', { name: journey.contact }).click();
            await expect(page).toHaveURL(journey.contactUrl);
            await expect(
                page.getByRole('button', { name: journey.send }),
            ).toBeVisible();

            expect(page.context().pages()).toHaveLength(1);
        });
    }
});
```

Rzeczy, które mogą wymagać dostosowania **w teście** po pierwszym uruchomieniu (nie w aplikacji):

- jeśli adresy w HTML są bezwzględne (`http://web/projects/…`), asercja `href="${journey.projectPath}"` nie trafi — zamień ją na `expect(homeHtml).toContain(`${journey.projectPath}"`)`;
- jeśli strona nie ma elementu `<main>`, usuń `main ` z selektora linku usługi;
- jeśli polski adres kontaktu ma inną postać niż `/pl#contact` (np. `/pl/#contact`), dopasuj wyrażenie do rzeczywistego adresu i wpisz go do raportu;
- jeśli znacznik hreflang ma inną kolejność atrybutów, sprawdź go wyrażeniem regularnym na `hreflang="pl"` w dowolnym `<link rel="alternate" …>`.

Uruchom tylko nowy plik:

```bash
make e2e ARGS='demo-set.spec.ts'
```

Potem cały zestaw — portfolio pojawia się teraz na stronie głównej, którą mierzą i sprawdzają inne scenariusze:

```bash
make e2e
```

`make e2e` zatrzymuje Vite i przełącza usługi; po zakończeniu przywraca `APP_ENV=local`. Jeśli nie możesz uruchomić Dockera z Playwrightem, **nie zgłaszaj testu jako zielonego** — wpisz „E2E nieuruchomione" i przekaż człowiekowi obie komendy.

---

## Krok 6 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check'
```

```bash
make check
```

Commit:

```
feat(demo): add the neutral demo set and its catalog journey
```

W opisie PR podaj: wynik `make e2e` (albo że nie był uruchomiony), fakt, że strona główna w danych E2E ma teraz sekcję portfolio, oraz instrukcję dla instalacji demo: `APP_DEMO=true`, `DEMO_SEEDER=neutral`, `APP_PUBLIC_LOCALES=en,pl`, `APP_PUBLIC_DEFAULT=en`.

## Kryteria akceptacji

- [ ] `DEMO_SEEDER=neutral` daje 2 usługi, 3 realizacje (1 szkic), 2 polskie wersje realizacji, obrazy z wariantami, bez artykułów i stron pokazu.
- [ ] Drugi zasiew nie dodaje rekordów.
- [ ] Strona główna EN pokazuje 2 realizacje, PL — 1; linki są wewnętrzne.
- [ ] Realizacja bez pól problem/rozwiązanie/rezultat ma treść ze zdjęciami, powiązane usługi w języku strony i link do kontaktu.
- [ ] Szkic i brakujące tłumaczenie dają 404.
- [ ] Ścieżka E2E przechodzi w EN i PL w jednej karcie; pierwszy HTML zawiera treść, canonical, opis i hreflang.
- [ ] Istniejące scenariusze E2E (w tym budżety w `perf.spec.ts`) przechodzą bez zmian.

## Ograniczenia tego planu

- Kod nie był uruchamiany; powstał przed scaleniem PR 3–7, stąd krok 0.
- Język domyślny zestawu to angielski. Instalacja demo z polskim jako domyślnym wymagałaby odwrócenia danych — to decyzja przy pierwszym briefie.
- Zestaw nie ustawia nazwy firmy, logo ani motywu (ustawienia strony zostają domyślne) i nie ma sekcji zespołu, cennika ani opinii.
- Obrazy to kolorowe plansze z generatora. Kadrowanie i wygląd prawdziwych zdjęć ocenia się dopiero przy pierwszym briefie (D5).
- Nie obejmuje: blokady zapisu i wysyłki formularza w publicznym demo (ma własne testy w `DemoModeTest`), izolacji bazy, plików, cache i kolejek instalacji demo, ręcznej próby `demo:reset` z zestawem na jednorazowej bazie. Te trzy rzeczy plan 21 wymienia jako warunek publikacji demo i wymagają człowieka.
- Wygląd zestawu w czterech kompozycjach motywu nie jest sprawdzany.

## Warunki zatrzymania

- krok 0 nie znajduje którejś nazwy;
- `perf.spec.ts` albo inny istniejący scenariusz E2E jest czerwony po dodaniu portfolio do danych E2E — zgłoś wynik pomiaru, nie zmieniaj budżetu;
- do przejścia testu trzeba zmienić kod aplikacji (kontroler, komponent, model) — to znak błędu w jednym z PR 3–7; opisz go i zatrzymaj się;
- seeder wymaga fabryki, Fakera albo pliku graficznego;
- ten sam test jest czerwony po dwóch próbach naprawy.
