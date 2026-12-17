# PR 3 — listy usług i realizacji jako cele menu i przycisków

Źródło: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), uwaga F8 z [review](../../foundation/21-industry-profiles-review.md). Nie wymaga dodatkowej zgody. **Bez migracji.**

Plan jest instrukcją wykonawczą. Wykonuj kroki po kolei. Nie dodawaj niczego, czego tu nie ma.

## Problem

Publiczne listy `/services` i `/projects` istnieją (`routes/front.php:50,55`, nazwane trasy `services.index` i `projects.index`), ale redaktor nie może do nich podlinkować:

- `App\Enums\MenuItemType` nie ma takich typów; typ `external` wymaga adresu absolutnego, więc link psuje się przy zmianie domeny i języka.
- `App\Enums\HomeLinkTarget` (przyciski w sekcjach hero, CTA, cennik) też ich nie ma.

## Wynik końcowy

1. Dwa nowe typy pozycji menu: `service_index` i `project_index`.
2. Dwa nowe cele przycisków sekcji: `services` i `projects`.
3. Adres zawsze generuje backend z nazwanej trasy i języka — tak jak dla `article_index` i `articles`.

## Czego NIE robić

- **Żadnej migracji.** Kolumna `menu_items.type` to `string(16)`; `service_index` i `project_index` mają po 13 znaków. Akcje sekcji są w JSON.
- Nie ukrywaj nowych celów, gdy katalog jest pusty. Pusta lista ma własny stan na stronie publicznej. (Świadomie odłożone.)
- Nie zmieniaj istniejących typów ani ich kolejności. Nowe przypadki dopisujesz **bezpośrednio po** `ArticleIndex` / `Articles`.
- Nie edytuj ręcznie `resources/js/types/generated.d.ts` — plik jest generowany komendą.
- Nie zmieniaj `HomeLinkTarget::Portfolio` (to kotwica `#portfolio` na tej samej stronie, inny cel niż lista realizacji).
- Nie dotykaj seederów ani `DemoMenuItems`.

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c feat/catalog-link-targets origin/develop
```

Pliki untracked w katalogu roboczym (`docs/foundation/21-*.md`, `docs/superpowers/plans/2026-12-15-*.md`, `database/seeders/ArticleShowcaseSeeder.php`) nie należą do tego PR.

## Pliki

| Plik | Akcja |
| --- | --- |
| `app/Enums/MenuItemType.php` | 2 przypadki + komentarz |
| `app/Services/Navigation/PublicNavigation.php` | 2 gałęzie `case` |
| `database/factories/MenuItemFactory.php` | 2 stany |
| `app/Enums/HomeLinkTarget.php` | 2 przypadki |
| `app/Services/Home/HomeLinkResolver.php` | 2 × 2 gałęzie `match` |
| `resources/js/pages/admin/navigation/form.tsx` | 2 wpisy w `TYPES` |
| `lang/en/admin.php`, `lang/pl/admin.php`, `lang/de/admin.php` | po 4 klucze |
| `resources/js/types/generated.d.ts` | wygenerowany komendą |
| `tests/Feature/Content/PublicNavigationTest.php` | nowe testy |
| `tests/Feature/Admin/NavigationMenuAdminTest.php` | nowy test |
| `tests/Feature/Content/HomePageSectionsTest.php` | nowy test |
| `tests/Feature/Admin/HomeSectionAdminTest.php` | zmiana jednej oczekiwanej listy |

## Krok 1 — testy menu (najpierw, mają być czerwone)

### 1a. `tests/Feature/Content/PublicNavigationTest.php`

Dodaj import (kolejność alfabetyczna):

```php
use App\Services\Localization\LocalizedUrlGenerator;
```

Dopisz na końcu pliku:

```php
test('the menu links to the service and project lists in the locale of the page', function (string $locale) {
    $urls = app(LocalizedUrlGenerator::class);
    MenuItem::factory()->in(MenuLocation::Header, $locale)->serviceIndex()->create(['label' => 'Services', 'position' => 1]);
    MenuItem::factory()->in(MenuLocation::Header, $locale)->projectIndex()->create(['label' => 'Projects', 'position' => 2]);

    $header = app(PublicNavigation::class)->for(MenuLocation::Header, $locale);

    expect($header)->toHaveCount(2)
        ->and($header[0]->label)->toBe('Services')
        ->and($header[0]->href)->toBe($urls->url('services.index', [], $locale))
        ->and($header[1]->label)->toBe('Projects')
        ->and($header[1]->href)->toBe($urls->url('projects.index', [], $locale));

    $this->get($header[0]->href)->assertOk();
    $this->get($header[1]->href)->assertOk();
})->with(['en', 'pl']);

test('a catalog list item without a label is left out of the menu', function () {
    MenuItem::factory()->serviceIndex()->create(['label' => null]);

    expect(app(PublicNavigation::class)->for(MenuLocation::Header, 'en'))->toBe([]);
});
```

Przed uruchomieniem sprawdź w istniejących testach tego pliku, jak odczytywany jest wynik `PublicNavigation::for()`:

- jeśli elementy są obiektami `NavigationItemData` — zostaw `->label` i `->href`,
- jeśli to tablice — zamień na `['label']` i `['href']`.

Użyj tej samej formy, co istniejące testy w tym pliku. Nie zmieniaj kodu aplikacji, żeby dopasować go do testu.

### 1b. `tests/Feature/Admin/NavigationMenuAdminTest.php`

Dopisz na końcu pliku (wzoruj się na teście „admin menu changes clear the cache" z `PublicNavigationTest.php`):

```php
test('an editor adds links to the service and project lists', function (string $type) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->post(route('admin.navigation.store'), [
        'location' => 'header', 'locale' => 'en', 'type' => $type, 'label' => 'Catalog', 'open_in_new_tab' => false,
    ])->assertSessionHasNoErrors();

    expect(MenuItem::query()->where('type', $type)->where('label', 'Catalog')->exists())->toBeTrue();

    $this->actingAs($admin)->post(route('admin.navigation.store'), [
        'location' => 'header', 'locale' => 'en', 'type' => $type, 'label' => '', 'open_in_new_tab' => false,
    ])->assertSessionHasErrors('label');

    $this->actingAs($admin)->post(route('admin.navigation.store'), [
        'location' => 'header', 'locale' => 'en', 'type' => $type, 'label' => 'Catalog', 'url' => 'https://example.com', 'open_in_new_tab' => false,
    ])->assertSessionHasErrors('url');
})->with(['service_index', 'project_index']);
```

Jeśli w tym pliku brakuje importów `MenuItem` lub `User`, dodaj je. Jeśli plik ma własny helper do tworzenia administratora lub `beforeEach` wyłączające 2FA — użyj go zamiast tworzyć nowy.

Uruchom:

```bash
make test ARGS='--filter="PublicNavigationTest|NavigationMenuAdminTest"'
```

Oczekiwane: nowe testy czerwone (brak stanów fabryki i przypadków enum). Pozostałe zielone.

## Krok 2 — menu: implementacja

### 2a. `app/Enums/MenuItemType.php`

W komentarzu klasy dopisz pod linią o `ArticleIndex`:

```php
 * - `ServiceIndex` / `ProjectIndex` — the public list of services or projects,
```

Dopisz przypadki bezpośrednio po `case ArticleIndex = 'article_index';`:

```php
    case ServiceIndex = 'service_index';
    case ProjectIndex = 'project_index';
```

Metody `values()` i `requiresLabel()` bez zmian (nowe typy wymagają etykiety — tak ma być).

### 2b. `app/Services/Navigation/PublicNavigation.php`

W metodzie `resolveItem()`, w `switch ($item->type)`, dopisz bezpośrednio po gałęzi `case MenuItemType::ArticleIndex:` (po jej `break;`):

```php
            case MenuItemType::ServiceIndex:
                $href = $this->urls->url('services.index', [], $locale);
                break;

            case MenuItemType::ProjectIndex:
                $href = $this->urls->url('projects.index', [], $locale);
                break;
```

Nic więcej w tym pliku.

### 2c. `database/factories/MenuItemFactory.php`

Dopisz bezpośrednio po metodzie `articleIndex()`:

```php
    /**
     * Link to the public service list.
     */
    public function serviceIndex(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MenuItemType::ServiceIndex,
            'url' => null,
        ]);
    }

    /**
     * Link to the public project list.
     */
    public function projectIndex(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => MenuItemType::ProjectIndex,
            'url' => null,
        ]);
    }
```

### 2d. `resources/js/pages/admin/navigation/form.tsx`

W tablicy `TYPES` dopisz dwa wpisy bezpośrednio po `'article_index',`:

```ts
const TYPES: ItemType[] = [
    'page',
    'article',
    'article_index',
    'service_index',
    'project_index',
    'anchor',
    'external',
    'group',
];
```

Nie zmieniaj `TITLED_TYPES` ani logiki pól — nowe typy nie mają pól dodatkowych, tak jak `article_index`.

### 2e. Tłumaczenia — `admin.navigation.types`

W każdym z trzech plików dopisz dwa klucze bezpośrednio po `'article_index' => …,` w tablicy `'types'` sekcji nawigacji (tej, która zawiera też `'anchor'`, `'external'`, `'group'`).

`lang/en/admin.php`:

```php
            'service_index' => 'Service list',
            'project_index' => 'Project list',
```

`lang/pl/admin.php`:

```php
            'service_index' => 'Lista usług',
            'project_index' => 'Lista realizacji',
```

`lang/de/admin.php`:

```php
            'service_index' => 'Leistungsübersicht',
            'project_index' => 'Projektübersicht',
```

Uruchom:

```bash
make test ARGS='--filter="PublicNavigationTest|NavigationMenuAdminTest"'
```

Oczekiwane: zielone.

## Krok 3 — przyciski sekcji: testy (najpierw, mają być czerwone)

### 3a. `tests/Feature/Admin/HomeSectionAdminTest.php`

Znajdź linię (ok. 158):

```php
            ->where('linkTargets', ['contact', 'portfolio', 'articles', 'login', 'register', 'page'])
```

i zastąp ją:

```php
            ->where('linkTargets', ['contact', 'portfolio', 'articles', 'services', 'projects', 'login', 'register', 'page'])
```

Jeśli ta sama lista występuje w innym miejscu testów (sprawdź: `grep -rn "'articles', 'login'" tests`), popraw ją identycznie.

### 3b. `tests/Feature/Content/HomePageSectionsTest.php`

Przeczytaj istniejący test z linii ok. 205–222 (ten z `HomeLinkTarget::Portfolio` i oczekiwaniem `'url' => '#portfolio'`). Skopiuj jego strukturę **bez zmian w sposobie tworzenia sekcji** i dopisz na końcu pliku nowy test, w którym:

- sekcja hero ma `primaryAction: new HomeActionData(label: 'Services', target: HomeLinkTarget::Services)`,
- oraz `secondaryAction: new HomeActionData(label: 'Projects', target: HomeLinkTarget::Projects)`,
- oczekiwania to:

```php
            ->where('sections.0.content.primaryAction', ['label' => 'Services', 'url' => app(LocalizedUrlGenerator::class)->url('services.index', [], 'en')])
            ->where('sections.0.content.secondaryAction', ['label' => 'Projects', 'url' => app(LocalizedUrlGenerator::class)->url('projects.index', [], 'en')])
```

Nazwa testu: `'hero actions link to the service and project lists'`. Dodaj import `use App\Services\Localization\LocalizedUrlGenerator;`. Jeśli skopiowany test używa innego języka niż `en`, użyj tego samego języka w wywołaniach `url(…)`.

Uruchom:

```bash
make test ARGS='--filter="HomePageSectionsTest|HomeSectionAdminTest"'
```

Oczekiwane: nowy test i zmieniona asercja czerwone.

## Krok 4 — przyciski sekcji: implementacja

### 4a. `app/Enums/HomeLinkTarget.php`

Dopisz bezpośrednio po `case Articles = 'articles';`:

```php
    /** The public list of services. */
    case Services = 'services';
    /** The public list of projects (not the `#portfolio` section). */
    case Projects = 'projects';
```

### 4b. `app/Services/Home/HomeLinkResolver.php`

W `availableTargets()`, w `match ($target)`, dopisz po linii `HomeLinkTarget::Articles => Route::has('articles.index'),`:

```php
                HomeLinkTarget::Services => Route::has('services.index'),
                HomeLinkTarget::Projects => Route::has('projects.index'),
```

W `resolve()`, w `$url = match ($action->target)`, dopisz po linii `HomeLinkTarget::Articles => …,`:

```php
            HomeLinkTarget::Services => $this->urls->url('services.index', [], $locale),
            HomeLinkTarget::Projects => $this->urls->url('projects.index', [], $locale),
```

Oba `match` muszą obsłużyć oba nowe przypadki — brak któregokolwiek da `UnhandledMatchError`.

### 4c. Tłumaczenia — `admin.homeSections.targets`

W każdym z trzech plików dopisz dwa klucze bezpośrednio po `'articles' => …,` w tablicy `'targets'` (tej, która zawiera też `'contact'`, `'portfolio'`, `'login'`, `'register'`, `'page'`).

`lang/en/admin.php`:

```php
            'services' => 'Service list',
            'projects' => 'Project list',
```

`lang/pl/admin.php`:

```php
            'services' => 'Lista usług',
            'projects' => 'Lista realizacji',
```

`lang/de/admin.php`:

```php
            'services' => 'Leistungsübersicht',
            'projects' => 'Projektübersicht',
```

Uwaga: w `lang/*/admin.php` klucze `'services'` i `'projects'` występują w wielu innych tablicach. Edytuj **wyłącznie** tablicę `'targets'` opisaną wyżej. Po edycji sprawdź:

```bash
git diff -- lang
```

Diff musi pokazywać dokładnie 4 dodane linie na plik (2 w `types`, 2 w `targets`) i zero usuniętych.

Uruchom:

```bash
make test ARGS='--filter="HomePageSectionsTest|HomeSectionAdminTest"'
```

Oczekiwane: zielone.

## Krok 5 — typy TypeScript

```bash
make composer ARGS='types:generate'
```

```bash
git diff -- resources/js/types/generated.d.ts
```

Diff musi zawierać wyłącznie cztery nowe wartości: `'service_index'` i `'project_index'` w `MenuItemType` oraz `'services'` i `'projects'` w `HomeLinkTarget`. Jeśli pokazuje inne zmiany — zatrzymaj się i zgłoś, nie commituj ich.

## Krok 6 — weryfikacja

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make composer ARGS='types:check'
```

```bash
make npm ARGS='run types:check'
```

```bash
make npm ARGS='run check'
```

```bash
make composer ARGS='check:i18n'
```

```bash
make test
```

Jeśli PHPStan zgłosi nieobsłużony przypadek w innym `match` po `MenuItemType` lub `HomeLinkTarget`, dopisz tam nowe przypadki analogicznie do `ArticleIndex` / `Articles` i **wymień ten plik w raporcie**. Jeśli nie jest oczywiste, co ma zwracać — zatrzymaj się i zapytaj.

Uwaga: `npm run check` uruchamia Vitest, który kasuje manifest fontów działającego serwera Vite. Nie oceniaj po nim wyglądu w przeglądarce.

## Krok 7 — commit

```bash
git status --short
```

```bash
git diff
```

Dodaj pliki pojedynczo, po nazwie (lista z tabeli „Pliki"). Nie używaj `git add .` ani `git add -A`.

```bash
git diff --cached --stat
```

Komunikat (bez `--no-verify`):

```text
feat(navigation): link menus and actions to catalog lists
```

Nie pushuj. Nie otwieraj PR.

## Kryteria akceptacji

- [ ] Pozycja menu `service_index` / `project_index` daje adres z nazwanej trasy w języku menu (`en` i `pl`), a adres odpowiada 200.
- [ ] Pozycja bez etykiety jest odrzucana w panelu i pomijana publicznie; pole `url` jest dla niej zabronione.
- [ ] Zapis pozycji w panelu czyści cache nawigacji (istniejący mechanizm, bez zmian).
- [ ] Przycisk sekcji z celem `services` / `projects` dostaje adres z nazwanej trasy.
- [ ] Edytor sekcji udostępnia cele w kolejności: contact, portfolio, articles, services, projects, login, register, page.
- [ ] Etykiety istnieją w `en`, `pl`, `de`; `check:i18n` przechodzi.
- [ ] `generated.d.ts` zawiera tylko cztery nowe wartości.
- [ ] Brak migracji, brak zmian w seederach.

## Ograniczenia (wpisz do raportu)

- Cele są dostępne także przy pustym katalogu (lista pokaże pusty stan).
- Formularz menu w panelu nie był sprawdzany w przeglądarce.
- Seedery demo i paczki klienta nadal nie używają nowych typów — to zakres PR 7.

## Kiedy się zatrzymać i zapytać

- Wynik `PublicNavigation::for()` ma inną strukturę, niż opisano w kroku 1a, i nie widać wzorca w istniejących testach.
- `types:generate` zmienia coś poza czterema wartościami.
- Do przejścia testów trzeba zmienić plik spoza tabeli (poza przypadkiem PHPStan opisanym wyżej).
- Dwie nieudane próby naprawy tego samego błędu.
