# PR 5 — portfolio z wybranych realizacji

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), wiersz PR 5.
Kod w tym planie to wzorzec napisany na podstawie odczytu repozytorium. **Nie był uruchamiany.** Każdy krok zaczyna się od testu.

## Problem

Sekcja „portfolio" strony głównej to lista ręcznie wpisanych kafli z opcjonalnym adresem zewnętrznym. Nie zna katalogu realizacji: kafel nie prowadzi na stronę realizacji, a tytuł, zdjęcie i opis trzeba przepisywać i utrzymywać w dwóch miejscach. Renderer zakłada, że każdy link jest zewnętrzny ([home-sections.tsx](../../../resources/js/components/home/home-sections.tsx), `external: item.url ? true : undefined`).

## Wynik końcowy

- Treść sekcji portfolio ma nowe pole `projectIds` — uporządkowaną listę identyfikatorów realizacji (najwyżej 12).
- Strona pokazuje **najpierw wybrane realizacje w zapisanej kolejności, potem kafle ręczne**. Istniejące sekcje (bez `projectIds`) wyglądają tak jak dziś.
- Kafel realizacji: tytuł = nazwa, zdjęcie = okładka, opis = pole `problem`, link = strona realizacji w języku sekcji, link wewnętrzny.
- Realizacja nieopublikowana, usunięta albo bez wersji w języku strony jest pomijana bez błędu.
- W edytorze sekcji portfolio jest pole wielokrotnego wyboru realizacji.
- Działa tak samo dla sekcji strony głównej i dla sekcji podstron (`page_sections`), bo obie korzystają z tych samych klas.

## Czego NIE robić

- **Żadnej migracji.** Treść sekcji jest JSON-em; brak klucza `projectIds` oznacza pustą listę.
- Nie zmieniaj znaczenia istniejących pól (`items`, `title`, `description`) ani kolejności parametrów konstruktorów — nowe parametry dopisujesz **na końcu**, z wartością domyślną.
- Nie zmieniaj prymitywów design systemu (`resources/js/design-system/`), w tym `ProjectTile`, `CoverList`, `MultiSelectField`. Wszystkie potrzebne propsy już istnieją.
- Nie dodawaj nowego typu sekcji ani nowego typu pola formularza.
- Nie zmieniaj seederów.
- Nie edytuj ręcznie `resources/js/types/generated.d.ts`.

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c feat/portfolio-from-projects origin/develop
```

PR jest niezależny od PR 4 i PR 6. Jeśli PR 6 jest już w `develop`, pole `problem` może być `null` — kod poniżej to obsługuje.

## Pliki

| Plik | Zmiana |
| --- | --- |
| `app/Data/Home/PortfolioContentData.php` | + `projectIds` |
| `app/Data/Home/HomePortfolioItemData.php` | + `external` |
| `app/Http/Requests/Admin/HomeSections/HomeSectionContentRules.php` | reguły `projectIds` |
| `app/Actions/Home/BuildHomeSections.php` | kafle z realizacji |
| `app/Actions/Home/ListPortfolioProjectOptions.php` | nowy |
| `app/Data/Admin/HomeSections/HomeSectionEditorData.php` | + `projects` |
| `app/Http/Controllers/Admin/HomeSections/HomeSectionController.php` | przekazanie opcji |
| `app/Http/Controllers/Admin/Pages/PageSectionController.php` | przekazanie opcji |
| `resources/js/pages/admin/home-sections/section-form-values.ts` | `projectIds` |
| `resources/js/pages/admin/home-sections/section-form-values.test.ts` | aktualizacja 1 testu |
| `resources/js/pages/admin/home-sections/section-form.tsx` | pole wyboru |
| `resources/js/components/home/home-sections.tsx` | `external` z danych |
| `lang/{en,pl,de}/admin.php` | 2 klucze na plik |
| `resources/js/types/generated.d.ts` | generowany komendą |
| `tests/Feature/Content/HomePageSectionsTest.php` | + 1 test |
| `tests/Feature/Admin/HomeSectionAdminTest.php` | + 3 testy |

---

## Krok 1 — testy backendu (najpierw)

### 1a. `tests/Feature/Content/HomePageSectionsTest.php`

Dodaj importy `App\Models\Project` i `App\Models\ProjectTranslation`. Dopisz na końcu pliku:

```php
test('portfolio shows the selected projects in the saved order before the manual tiles', function () {
    $cover = MediaAsset::factory()->withVariants()->create(['alt' => 'Loft interior']);
    $second = Project::factory()->create(['published' => true, 'slug' => 'loft', 'name' => 'Loft', 'problem' => 'Dark attic', 'cover_media_id' => $cover->id]);
    $first = Project::factory()->create(['published' => true, 'slug' => 'villa', 'name' => 'Villa', 'cover_media_id' => null]);
    $draft = Project::factory()->create(['published' => false, 'slug' => 'draft']);
    ProjectTranslation::factory()->for($second)->create(['locale' => 'pl', 'slug' => 'poddasze', 'name' => 'Poddasze', 'problem' => 'Ciemne poddasze']);

    $content = new PortfolioContentData(
        items: [new PortfolioItemData(title: 'Shop', url: 'https://shop.example.com')],
        title: 'Our work',
        projectIds: [$first->id, $draft->id, 999999, $second->id],
    );
    HomeSection::factory()->ofType(HomeSectionType::Portfolio)->enabled()->create(['content' => $content]);
    HomeSection::factory()->ofType(HomeSectionType::Portfolio)->enabled()->create(['locale' => 'pl', 'content' => $content]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->has('sections.0.content.items', 3)
        ->where('sections.0.content.items.0.title', 'Villa')
        ->where('sections.0.content.items.0.url', route('projects.show', ['slug' => 'villa']))
        ->where('sections.0.content.items.0.external', false)
        ->where('sections.0.content.items.0.image', null)
        ->where('sections.0.content.items.1.title', 'Loft')
        ->where('sections.0.content.items.1.description', 'Dark attic')
        ->where('sections.0.content.items.1.imageAlt', 'Loft interior')
        ->where('sections.0.content.items.2.title', 'Shop')
        ->where('sections.0.content.items.2.external', true));

    // Only the project that exists in Polish is shown on the Polish page.
    $this->get('/pl')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia
        ->has('sections.0.content.items', 2)
        ->where('sections.0.content.items.0.title', 'Poddasze')
        ->where('sections.0.content.items.0.description', 'Ciemne poddasze')
        ->where('sections.0.content.items.0.external', false)
        ->where('sections.0.content.items.1.title', 'Shop'));
});
```

Jeśli strona główna po polsku nie jest pod `/pl` w istniejących testach tego pliku, użyj adresu, którego one używają (`grep -n "get('/pl" tests/Feature/Content/HomePageSectionsTest.php`).

### 1b. `tests/Feature/Admin/HomeSectionAdminTest.php`

Dodaj importy `App\Models\Project` i `App\Models\ProjectTranslation`. Dopisz na końcu pliku:

```php
test('portfolio stores the selected projects in order', function () {
    $editor = User::factory()->editor()->create();
    $portfolio = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create();
    [$a, $b] = [Project::factory()->create(), Project::factory()->create()];

    $this->actingAs($editor)->put(route('admin.home-sections.update', $portfolio), [
        'updated_at' => $portfolio->updated_at?->toIso8601String(),
        'content' => ['title' => 'Our work', 'description' => null, 'items' => [], 'projectIds' => [$b->id, $a->id]],
    ])->assertSessionHasNoErrors();

    expect($portfolio->fresh()?->content->projectIds)->toBe([$b->id, $a->id]);
});

test('portfolio rejects unknown, repeated and too many projects and stores nothing', function (Closure $ids, string $error) {
    $editor = User::factory()->editor()->create();
    $portfolio = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create();

    $this->actingAs($editor)->putJson(route('admin.home-sections.update', $portfolio), [
        'updated_at' => $portfolio->updated_at?->toIso8601String(),
        'content' => ['title' => null, 'description' => null, 'items' => [], 'projectIds' => $ids()],
    ])->assertStatus(422)->assertJsonValidationErrors($error);

    expect($portfolio->fresh()?->content->projectIds)->toBe([]);
})->with([
    'unknown id' => [fn () => [999999], 'content.projectIds.0'],
    'repeated id' => [fn () => array_fill(0, 2, Project::factory()->create()->id), 'content.projectIds.0'],
    'too many' => [fn () => Project::factory()->count(13)->create()->pluck('id')->all(), 'content.projectIds'],
]);

test('the edit screen of a portfolio offers the projects that exist in the section language', function () {
    $editor = User::factory()->editor()->create();
    $loft = Project::factory()->create(['name' => 'Loft']);
    Project::factory()->create(['name' => 'Villa']);
    ProjectTranslation::factory()->for($loft)->create(['locale' => 'pl', 'name' => 'Poddasze']);

    $english = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create();
    $polish = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create(['locale' => 'pl']);
    $hero = HomeSection::factory()->ofType(HomeSectionType::Hero)->create();

    $this->actingAs($editor)->get(route('admin.home-sections.edit', $english))->assertInertia(fn ($page) => $page
        ->has('projects', 2)
        ->where('projects.0.label', 'Loft')
        ->where('projects.1.label', 'Villa'));
    $this->actingAs($editor)->get(route('admin.home-sections.edit', $polish))->assertInertia(fn ($page) => $page
        ->has('projects', 1)
        ->where('projects.0', ['id' => $loft->id, 'label' => 'Poddasze']));
    $this->actingAs($editor)->get(route('admin.home-sections.edit', $hero))->assertInertia(fn ($page) => $page
        ->has('projects', 0));
});
```

Jeśli plik nie importuje `Closure`, a inne testy z `Closure` w tym pliku działają bez importu — nie dodawaj. W przeciwnym razie dodaj `use Closure;` tak jak w sąsiednich plikach testów.

### 1c. Uruchom

```bash
make test ARGS='--filter="HomePageSectionsTest|HomeSectionAdminTest"'
```

Oczekiwane: nowe testy CZERWONE (nieznany parametr `projectIds`, brak propa `projects`, brak `external`), wszystkie stare ZIELONE.

---

## Krok 2 — dane

`app/Data/Home/PortfolioContentData.php` — dopisz parametr **na końcu** konstruktora i opis w PHPDoc:

```php
    /**
     * @param  list<PortfolioItemData>  $items
     * @param  list<int>  $projectIds  Catalog projects shown before the manual tiles, in this order.
     */
    public function __construct(
        #[DataCollectionOf(PortfolioItemData::class)]
        public array $items = [],
        public ?string $title = null,
        public ?string $description = null,
        public array $projectIds = [],
    ) {}
```

`app/Data/Home/HomePortfolioItemData.php` — dopisz na końcu konstruktora:

```php
        public bool $external = true,
```

i dopisz do docblocka klasy zdanie: `` `external` is false for a tile that links to a project of this site. ``

---

## Krok 3 — walidacja

`app/Http/Requests/Admin/HomeSections/HomeSectionContentRules.php`, gałąź `HomeSectionType::Portfolio`:

- zmień `'content' => ['required', 'array:title,description,items'],` na `'content' => ['required', 'array:title,description,items,projectIds'],`
- dopisz dwie reguły po `content.items.*.url`:

```php
                'content.projectIds' => ['sometimes', 'array', 'list', 'max:'.PortfolioContentData::MAX_ITEMS],
                'content.projectIds.*' => ['integer', 'distinct', Rule::exists(Project::class, 'id')],
```

- dodaj import `use App\Models\Project;` (`Rule` jest już zaimportowane).

`sometimes` jest celowe: zapisane sekcje i starsze formularze nie wysyłają tego klucza.

Jedno ryzyko: formularz HTML może wysłać identyfikatory jako teksty (`"3"`). Reguła `integer` je przepuści. Dlatego builder w kroku 4 rzutuje identyfikatory przez `intval`, a formularz w kroku 7 wysyła liczby. Jeśli test „stores the selected projects in order" jest czerwony wyłącznie przez typ (`'3'` zamiast `3`) — STOP, zgłoś; nie dodawaj rzutowania w modelu ani w klasie danych.

---

## Krok 4 — budowanie kafli

`app/Actions/Home/BuildHomeSections.php`.

1. Dodaj do konstruktora (na końcu) `private readonly LocalizationConfig $config,` — import `App\Services\Localization\LocalizationConfig`. Sprawdź najpierw, czy klasa nie ma już tej zależności pod inną nazwą (`grep -n "LocalizationConfig" app/Actions/Home/BuildHomeSections.php`).
2. Dodaj importy `App\Models\Project`.
3. Zamień gałąź `$content instanceof PortfolioContentData` na:

```php
            $content instanceof PortfolioContentData => new HomePortfolioData(
                title: $content->title,
                description: $content->description,
                items: [
                    ...$this->projectTiles($content->projectIds, $locale),
                    ...array_map(fn ($item): HomePortfolioItemData => new HomePortfolioItemData(
                        title: $item->title,
                        category: $item->category,
                        description: $item->description,
                        image: $this->image($item->imageId, $images),
                        imageAlt: $this->imageAlt($item->imageId, $images),
                        url: $item->url,
                    ), $content->items),
                ],
            ),
```

4. Dodaj metodę prywatną (obok `image()`):

```php
    /**
     * Tiles of the selected catalog projects, in the saved order. A project
     * that is unpublished, deleted or has no version in the language is left out.
     *
     * @param  array<int, mixed>  $ids
     * @return list<HomePortfolioItemData>
     */
    private function projectTiles(array $ids, string $locale): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        if ($ids === []) {
            return [];
        }

        $isDefault = $locale === $this->config->getPublicDefault();
        $projects = Project::query()
            ->whereKey($ids)
            ->where('published', true)
            ->with('cover', 'translations')
            ->get()
            ->keyBy('id');

        $tiles = [];
        foreach ($ids as $id) {
            $project = $projects->get($id);
            if ($project === null) {
                continue;
            }

            $version = $isDefault ? $project : $project->translations->firstWhere('locale', $locale);
            if ($version === null) {
                continue;
            }

            $tiles[] = new HomePortfolioItemData(
                title: $version->name,
                category: null,
                description: $version->problem,
                image: $project->cover === null ? null : MediaImageData::fromAsset($project->cover),
                imageAlt: $project->cover->alt ?? '',
                url: $this->urls->url('projects.show', ['slug' => $version->slug], $locale),
                external: false,
            );
        }

        return $tiles;
    }
```

`MediaImageData` jest już używane w tym pliku; jeśli nie jest zaimportowane, dodaj import `App\Data\Media\MediaImageData`.

Uwaga dla PHPStan: `$version` jest typu `Project|ProjectTranslation`; oba mają `name`, `problem`, `slug`. Jeśli analiza statyczna zgłosi błąd typu, rozdziel na dwa jawne przypadki `if ($isDefault) { ... } else { ... }` zamiast dodawać `@phpstan-ignore`.

```bash
make test ARGS='--filter=HomePageSectionsTest'
```

Nowy test zielony, stare zielone. Stary test „portfolio thumbnails are resolved…" ma nadal przechodzić bez zmian.

---

## Krok 5 — opcje dla edytora

Utwórz klasę:

```bash
make artisan ARGS='make:class Actions/Home/ListPortfolioProjectOptions --no-interaction'
```

Treść:

```php
<?php

namespace App\Actions\Home;

use App\Data\Listing\RecordOptionData;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Services\Localization\LocalizationConfig;

/**
 * Projects an editor can show in a `portfolio` section of a language: every
 * project in the default language, otherwise the ones translated to it.
 * Drafts are listed too; the public page shows them once published.
 */
class ListPortfolioProjectOptions
{
    public function __construct(private readonly LocalizationConfig $config) {}

    /**
     * @return list<RecordOptionData>
     */
    public function handle(string $locale): array
    {
        $names = $locale === $this->config->getPublicDefault()
            ? Project::query()->orderBy('name')->orderBy('id')->limit(RecordOptionData::LIMIT)->pluck('name', 'id')
            : ProjectTranslation::query()->where('locale', $locale)->orderBy('name')->orderBy('project_id')->limit(RecordOptionData::LIMIT)->pluck('name', 'project_id');

        $options = [];
        foreach ($names as $id => $name) {
            $options[] = new RecordOptionData(id: (int) $id, label: (string) $name);
        }

        return $options;
    }
}
```

`app/Data/Admin/HomeSections/HomeSectionEditorData.php` — dopisz **na końcu** konstruktora i w PHPDoc:

```php
     * @param  list<RecordOptionData>  $projects  Catalog projects a portfolio section can show; empty for other types.
```

```php
        public array $projects = [],
```

plus import `App\Data\Listing\RecordOptionData`.

W obu kontrolerach (`HomeSectionController::edit`, `PageSectionController::edit`):

- dodaj parametr metody `ListPortfolioProjectOptions $projectOptions` (wstrzyknięcie przez metodę, tak jak `ShareRecordHistory` w `HomeSectionController::edit`);
- dopisz argument do `new HomeSectionEditorData(...)`:

```php
            projects: $homeSection->type === HomeSectionType::Portfolio ? $projectOptions->handle($homeSection->locale) : [],
```

  w `PageSectionController` zmienna nazywa się `$pageSection`;
- dodaj importy `App\Actions\Home\ListPortfolioProjectOptions` i (jeśli brak) `App\Enums\HomeSectionType`.

Kolejność parametrów metody kontrolera: nowy parametr dopisz **po** istniejących; parametry tras (`Page $page`, `PageSection $pageSection`) zostają na swoich miejscach.

```bash
make test ARGS='--filter="HomePageSectionsTest|HomeSectionAdminTest"'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

Wszystkie zielone. Jeśli istnieje osobny plik testów sekcji podstron (`ls tests/Feature/Admin | grep -i PageSection`), uruchom go też — ma zostać zielony.

---

## Krok 6 — typy

```bash
make composer ARGS='types:generate'
```

`git diff -- resources/js/types/generated.d.ts` ma pokazać dokładnie trzy dodane właściwości: `projectIds` w `PortfolioContentData`, `external` w `HomePortfolioItemData`, `projects` w `HomeSectionEditorData`. Cokolwiek więcej → STOP, zgłoś.

---

## Krok 7 — edytor sekcji

### 7a. `section-form-values.ts`

- w typie `SectionFormValues` dopisz po `stats`:

```ts
    /** Ids of the catalog projects of a `portfolio` section, as strings. */
    projectIds: string[];
```

- w stałej `blank` dopisz `projectIds: [],`
- w `toFormValues`, gałąź `case 'portfolio'`, dopisz do zwracanego obiektu:

```ts
                projectIds: (section.content.projectIds ?? []).map(String),
```

- w `toContent`, gałąź `case 'portfolio'`, dopisz:

```ts
                projectIds: values.projectIds.map(Number),
```

### 7b. `section-form-values.test.ts`

Test „round-trips portfolio projects with optional fields as null":

- do obiektu `content` na wejściu dopisz `projectIds: [7, 2],`
- dopisz asercję `expect(values.projectIds).toEqual(['7', '2']);`
- do oczekiwanego wyniku `toContent('portfolio', values)` dopisz `projectIds: [7, 2],`

Jeśli inne testy w pliku porównują cały obiekt `toFormValues(...)` przez `toEqual` i teraz są czerwone przez brak `projectIds: []` — dopisz tam `projectIds: []`. Nie zmieniaj niczego innego.

### 7c. `section-form.tsx`

- import: `import { multiSelectLabels } from '@/lib/multi-select-labels';`
- w destrukturyzacji `const { section, linkTargets, pages } = editor;` dopisz `projects`;
- w `case 'portfolio'` wstaw nowe pole **między** `description` a repeater `items`:

```tsx
                    {
                        type: 'multiSelect',
                        name: 'projectIds',
                        label: t('admin.homeSections.fields.projectRecords'),
                        hint: t('admin.homeSections.fields.projectRecordsHint'),
                        options: projects.map((option) => ({
                            value: String(option.id),
                            label: option.label,
                        })),
                        labels: multiSelectLabels(t),
                        max: MAX_PROJECTS,
                    },
```

Wzorzec identycznego pola: [projects/form.tsx](../../../resources/js/pages/admin/projects/form.tsx), pole `service_ids`.

### 7d. Tłumaczenia

W `lang/{en,pl,de}/admin.php`, w tablicy `homeSections.fields` (tam, gdzie jest klucz `projectUrlHint`; **nie** w tablicy `projects` najwyższego poziomu), dopisz bezpośrednio po `projectUrlHint`:

| Klucz | en | pl | de |
| --- | --- | --- | --- |
| `projectRecords` | `Projects from the catalog` | `Realizacje z katalogu` | `Projekte aus dem Katalog` |
| `projectRecordsHint` | `Shown first, in this order, with their cover and a link to the project page. The tiles below follow.` | `Pokazywane jako pierwsze, w tej kolejności, z okładką i linkiem do strony realizacji. Kafle poniżej są wyświetlane po nich.` | `Werden zuerst in dieser Reihenfolge angezeigt, mit Titelbild und Link zur Projektseite. Die Kacheln unten folgen danach.` |

`git diff --stat -- lang` → 3 pliki, po 2 dodane linie, 0 usuniętych.

---

## Krok 8 — renderer

`resources/js/components/home/home-sections.tsx`, funkcja `PortfolioSection`. Dokładnie dwie zmiany:

1. w `CoverList`:

```tsx
                            external: item.url ? item.external : undefined,
```

   (zamiast `external: item.url ? true : undefined,`)

2. w `ProjectTile`, w `<Link href={item.url} external ...>` zamień goły atrybut `external` na:

```tsx
                                                external={item.external}
```

Nic innego w tym pliku nie zmieniaj.

---

## Krok 9 — weryfikacja i commit

```bash
make test ARGS='--filter="HomePageSectionsTest|HomeSectionAdminTest"'
```

```bash
make npm ARGS='run check'
```

```bash
make check
```

Po `npm run check` nie oceniaj wyglądu w przeglądarce bez restartu Vite.

Commit:

```
feat(home): show catalog projects in the portfolio section
```

## Kryteria akceptacji

- [ ] Sekcja bez `projectIds` renderuje się identycznie jak przed zmianą (stary test bez modyfikacji).
- [ ] Wybrane realizacje są pierwsze, w zapisanej kolejności; kafle ręczne po nich.
- [ ] Realizacja nieopublikowana, nieistniejąca lub bez tłumaczenia w języku strony jest pomijana.
- [ ] Kafel realizacji ma `external: false`, kafel ręczny `true`.
- [ ] Walidacja odrzuca nieznany i powtórzony identyfikator oraz więcej niż 12.
- [ ] Edytor dostaje opcje tylko dla sekcji portfolio i tylko realizacje istniejące w języku sekcji.
- [ ] Brak migracji; `git diff --stat origin/develop` pokazuje wyłącznie pliki z tabeli.

## Ograniczenia tego planu

- Kod nie był uruchamiany.
- Kafli może być łącznie 24 (12 realizacji + 12 ręcznych). Wspólnego limitu nie wprowadzamy; jeśli układ bento wygląda źle przy takiej liczbie, to decyzja na etap briefu.
- Kafel realizacji nie ma kategorii (`category: null`). Kategoria z powiązanej usługi to osobna decyzja.
- Edytor pokazuje najwyżej 500 realizacji (`RecordOptionData::LIMIT`) bez komunikatu o obcięciu.
- Wygląd pola w edytorze i linków wewnętrznych w obu układach (bento, editorial) wymaga oceny człowieka.
- Nie ma testu przeglądarkowego klikania w pole wyboru; chroni je test jednostkowy mapowania wartości.

## Warunki zatrzymania

- stary test portfolio jest czerwony po kroku 4;
- `types:generate` zmienia coś poza trzema właściwościami;
- TypeScript odrzuca pole `multiSelect` w `section-form.tsx` (np. `name` nie pasuje do typu) — zgłoś treść błędu, nie rzutuj przez `as any`;
- `ui-contract` zgłasza naruszenie;
- ten sam test jest czerwony po dwóch próbach naprawy.
