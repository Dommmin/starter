# PR 4 — powiązane usługi, kontakt z detalu i poprawki importu

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), wiersz PR 4.
Kod w tym planie to wzorzec napisany na podstawie odczytu repozytorium. **Nie był uruchamiany.** Dlatego każdy krok zaczyna się od testu i podaje, jak ma wyglądać porażka.

## Problem

1. Strona realizacji nie pokazuje usług, z którymi jest powiązana, choć relacja `project_service` istnieje.
2. Strony realizacji i usługi kończą się tylko ogólnym `QuoteCta`. Nie ma linku do sekcji kontaktowej.
3. Import manifestu v1 odrzuca paczkę, w której dwie realizacje wskazują tę samą usługę (`distinct:strict` działa na całą paczkę, nie na jedną realizację).
4. Ponowny import paczki bez pola `translations` kasuje tłumaczenia dodane ręcznie w panelu.

Punkty 1–4 były rozwiązane na gałęzi `origin/codex/commercial-delivery`, która nie trafiła do `develop`. Odzyskujemy tylko te cztery rzeczy.

## Wynik końcowy

- `projects/show` dostaje `services` (lista `{title, url}` opublikowanych usług w języku strony, w kolejności katalogu) i `contactUrl`.
- `services/show` dostaje `contactUrl`.
- `contactUrl` to adres strony głównej w języku strony z kotwicą `#contact`, **albo `null`, gdy w tym języku nie ma włączonej sekcji kontaktowej**.
- Nowy komponent `NextSteps` renderuje listę usług i przycisk kontaktu; nie renderuje nic, gdy nie ma ani jednego, ani drugiego.
- Import: dwie realizacje mogą wskazać tę samą usługę; brak pola `translations` zostawia tłumaczenia, jawna pusta mapa je usuwa.

## Czego NIE robić

- Nie rób `git merge`, `git cherry-pick` ani `git checkout` plików z `origin/codex/commercial-delivery`. Wolno tylko czytać: `git show "origin/codex/commercial-delivery:ŚCIEŻKA"`.
- Nie przenoś z tamtej gałęzi: seederów (Forma, Pion, Sygnał), zmian w `ContactMessageController`, hooka `useAlternateUrls`, zmian w menu.
- Żadnej migracji. Żadnych zmian w `app/Themes/`, `resources/css/`, prymitywach `resources/js/design-system/`.
- `NextSteps` trafia do `resources/js/components/content/`, nie do design systemu. Bez `className` i `style`.
- Nie usuwaj `<QuoteCta />` z ekranów.
- Nie edytuj ręcznie `resources/js/types/generated.d.ts`.

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c feat/related-services-next-steps origin/develop
```

Jeśli `git status --short` pokazuje zmienione pliki śledzone — STOP, zgłoś. Pliki nieśledzone (`??`) zostaw.

## Pliki

| Plik | Zmiana |
| --- | --- |
| `app/Data/Content/PublicRelatedLinkData.php` | nowy |
| `app/Data/Content/PublicProjectData.php` | + `services`, `contactUrl` |
| `app/Data/Content/PublicServiceData.php` | + `contactUrl` |
| `app/Http/Controllers/Content/PublicProjectController.php` | `serviceLinks()`, `contactUrl()` |
| `app/Http/Controllers/Content/PublicServiceController.php` | `contactUrl()` |
| `resources/js/components/content/next-steps.tsx` | nowy |
| `resources/js/pages/public/projects/show.tsx` | użycie `NextSteps` |
| `resources/js/pages/public/services/show.tsx` | użycie `NextSteps` |
| `lang/en/public.php`, `lang/pl/public.php`, `lang/de/public.php` | 2 klucze na plik |
| `resources/js/types/generated.d.ts` | generowany komendą |
| `app/Support/Import/ClientManifest.php` | poprawki importu |
| `app/Actions/Import/ImportClientManifest.php` | poprawki importu |
| `tests/Feature/Content/PublicProjectTest.php` | + 2 testy |
| `tests/Feature/Content/PublicServiceTest.php` | + 1 test |
| `tests/Feature/Console/ClientManifestTest.php` | + testy z gałęzi origin |

Dwa commity: najpierw import (krok A), potem strony (krok B).

---

## Krok A — poprawki importu

### A1. Testy (najpierw)

Wypisz testy dodane na gałęzi origin:

```bash
git diff c485c88f f547c6fc -- tests/Feature/Console/ClientManifestTest.php
```

Dopisz do `tests/Feature/Console/ClientManifestTest.php` **dokładnie dodane linie (`+`)** z tego diffu. Nie usuwaj istniejących testów. Jeśli diff usuwa lub zmienia istniejącą asercję — przenieś tę zmianę, ale wypisz ją w raporcie.

Uruchom:

```bash
make test ARGS='--filter=ClientManifestTest'
```

Oczekiwane: nowe testy CZERWONE (błąd walidacji `services` albo znikające tłumaczenia), stare ZIELONE. Jeśli nowe są zielone przed zmianą kodu — STOP, zgłoś.

### A2. Kod

Wypisz zmianę:

```bash
git diff c485c88f f547c6fc -- app/Support/Import/ClientManifest.php app/Actions/Import/ImportClientManifest.php
```

Oba pliki nie zmieniły się w `develop` od `c485c88f`, więc diff nakłada się wprost. Sprawdź to przed edycją:

```bash
git diff --stat c485c88f HEAD -- app/Support/Import app/Actions/Import
```

Wynik ma być pusty. Jeśli nie jest — STOP, zgłoś.

Przenieś ręcznie (edycją plików) te zmiany i nic więcej:

**`ClientManifest.php`**

- w mapowaniu usługi i realizacji zamień `'translations' => self::translations($item, [...])` na `...self::translationValues($item, [...])`;
- `'services' => array_values(array_unique($project['services'] ?? []))`;
- w regule `manifest.projects.*.services.*` usuń `'distinct:strict'` (zostają `required`, `string`, `in_array:manifest.services.*.key`);
- dodaj metodę `translationValues()`: zwraca `['translations' => null]`, gdy pozycja nie ma klucza `translations`, a w przeciwnym razie `['translations' => self::translations(...)]`. Treść metody weź z diffu.

**`ImportClientManifest.php`**

- `$keepTranslations = array_key_exists('translations', $values) && $values['translations'] === null;`
- `saveService()` i `saveProject()` dostają parametr `bool $keepTranslations`; przy aktualizacji przekazują `$keepTranslations ? null : $values['translations']`, przy tworzeniu `$values['translations'] ?? []`;
- porównanie konfliktu dla pola `translations` używa `$this->currentTranslations($target)` tak jak w diffie.

### A3. Weryfikacja i commit

```bash
make test ARGS='--filter=ClientManifestTest'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

Oba zielone → commit **tylko** trzech plików kroku A:

```
fix(import): share services across projects and keep translations
```

---

## Krok B — powiązane usługi i kontakt

### B1. Testy backendu (najpierw)

Dopisz na końcu `tests/Feature/Content/PublicProjectTest.php`. Uzupełnij importy na górze pliku o brakujące klasy (`HomeSection`, `HomeSectionType`, `Service`, `ServiceTranslation`).

```php
test('the detail links the published services of the project in the page language, in catalog order', function () {
    $project = Project::factory()->create(['published' => true, 'slug' => 'loft']);
    ProjectTranslation::factory()->for($project)->create(['locale' => 'pl', 'slug' => 'poddasze', 'name' => 'Poddasze']);

    $second = Service::factory()->create(['published' => true, 'slug' => 'lighting', 'name' => 'Lighting', 'position' => 2]);
    $first = Service::factory()->create(['published' => true, 'slug' => 'interiors', 'name' => 'Interiors', 'position' => 1]);
    $draft = Service::factory()->create(['published' => false, 'slug' => 'draft', 'name' => 'Draft', 'position' => 3]);
    ServiceTranslation::factory()->for($first)->create(['locale' => 'pl', 'slug' => 'wnetrza', 'name' => 'Wnętrza']);
    $project->services()->sync([$second->id, $first->id, $draft->id]);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->has('services', 2)
        ->where('services.0', ['title' => 'Interiors', 'url' => route('services.show', ['slug' => 'interiors'])])
        ->where('services.1.title', 'Lighting'));

    // Only the service that exists in Polish is linked on the Polish page.
    $this->get('/pl/projects/poddasze')->assertInertia(fn ($page) => $page
        ->has('services', 1)
        ->where('services.0.title', 'Wnętrza'));
});

test('the detail offers the contact section only when the language has one enabled', function () {
    Project::factory()->create(['published' => true, 'slug' => 'loft']);

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page->where('contactUrl', null));

    HomeSection::factory()->ofType(HomeSectionType::Contact)->enabled()->create();

    $this->get('/projects/loft')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
});
```

Dopisz na końcu `tests/Feature/Content/PublicServiceTest.php` (dodaj importy `HomeSection`, `HomeSectionType`):

```php
test('the detail offers the contact section only when the language has one enabled', function () {
    Service::factory()->create(['published' => true, 'slug' => 'interiors']);

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page->where('contactUrl', null));

    HomeSection::factory()->ofType(HomeSectionType::Contact)->enabled()->create();

    $this->get('/services/interiors')->assertInertia(fn ($page) => $page
        ->where('contactUrl', route('home').'#contact'));
});
```

Zanim uruchomisz, sprawdź trzy założenia testów. Jeśli któreś jest fałszywe, popraw **test**, nie aplikację, i wpisz to do raportu:

- `ServiceTranslation::factory()` istnieje (`ls database/factories | grep ServiceTranslation`);
- kolumna `services.position` istnieje (`grep -rn "position" database/migrations | grep -i service`);
- stan fabryki `enabled()` i `ofType()` istnieją w `database/factories/HomeSectionFactory.php`.

```bash
make test ARGS='--filter="PublicProjectTest|PublicServiceTest"'
```

Oczekiwane: trzy nowe testy CZERWONE z powodu braku właściwości `services` / `contactUrl` w propsach. Błąd SQL albo „factory not found" oznacza błąd w teście.

### B2. Dane

Nowy plik `app/Data/Content/PublicRelatedLinkData.php`:

```php
<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A labelled link to a related public record (e.g. a service of a project).
 */
#[TypeScript]
class PublicRelatedLinkData extends Data
{
    public function __construct(
        public string $title,
        public string $url,
    ) {}
}
```

`PublicProjectData` — dopisz **na końcu** listy parametrów konstruktora (po `ogImage`), z opisem w PHPDoc konstruktora:

```php
    /**
     * @param  list<PublicRelatedLinkData>  $services  Published services of the project in the page language.
     * @param  string|null  $contactUrl  Contact section of the home page; null when the language has none.
     */
```

```php
        public array $services = [],
        public ?string $contactUrl = null,
```

`PublicServiceData` — dopisz na końcu `public ?string $contactUrl = null,`.

### B3. Kontrolery

`PublicProjectController`:

- dodaj do konstruktora `private readonly HomeSectionRepository $sections,` (`App\Repositories\Home\HomeSectionRepository`);
- w `show()` dopisz do `new PublicProjectData(...)`:

```php
            services: $this->serviceLinks($project, $locale),
            contactUrl: $this->contactUrl($locale),
```

- dodaj metody:

```php
    /**
     * Published services of the project that exist in the language, in catalog order.
     *
     * @return list<PublicRelatedLinkData>
     */
    private function serviceLinks(Project $project, string $locale): array
    {
        $isDefault = $locale === $this->config->getPublicDefault();
        $services = $project->services()
            ->where('published', true)
            ->with('translations')
            ->orderBy('services.position')
            ->orderBy('services.id')
            ->get();

        $links = [];
        foreach ($services as $service) {
            if ($isDefault) {
                $links[] = new PublicRelatedLinkData($service->name, $this->urls->url('services.show', ['slug' => $service->slug], $locale));

                continue;
            }

            $translation = $service->translations->firstWhere('locale', $locale);
            if ($translation !== null) {
                $links[] = new PublicRelatedLinkData($translation->name, $this->urls->url('services.show', ['slug' => $translation->slug], $locale));
            }
        }

        return $links;
    }

    /**
     * Address of the contact section of the home page, when the language has one enabled.
     */
    private function contactUrl(string $locale): ?string
    {
        $hasContact = $this->sections->enabledFor($locale)
            ->contains(fn (HomeSection $section): bool => $section->type === HomeSectionType::Contact);

        return $hasContact ? $this->urls->url('home', [], $locale).'#contact' : null;
    }
```

`PublicServiceController`: ten sam wstrzyknięty `HomeSectionRepository`, ta sama metoda `contactUrl()` i `contactUrl: $this->contactUrl($locale),` w `new PublicServiceData(...)`. Dwie identyczne, sześcioliniowe metody w dwóch kontrolerach są w porządku — nie twórz dla nich traitu ani serwisu.

Sprawdź przed zapisem:

- czy kotwica sekcji kontaktowej to faktycznie `contact`: `grep -n "function anchor" -A12 app/Enums/HomeSectionType.php`. Jeśli inna — użyj `HomeSectionType::Contact->anchor()` zamiast literału i popraw asercję testu;
- czy `HomeSection::$type` jest rzutowany na enum (`grep -n "HomeSectionType" app/Models/HomeSection.php`).

```bash
make test ARGS='--filter="PublicProjectTest|PublicServiceTest"'
```

Wszystkie zielone → dalej.

### B4. Typy

```bash
make composer ARGS='types:generate'
```

`git diff -- resources/js/types/generated.d.ts` ma pokazać tylko: nowy typ `PublicRelatedLinkData`, `services` i `contactUrl` w `PublicProjectData`, `contactUrl` w `PublicServiceData`. Inne zmiany → STOP, zgłoś.

### B5. Tłumaczenia

W każdym z `lang/{en,pl,de}/public.php` dodaj **dwa klucze**. Nic nie usuwaj i nie zmieniaj istniejących wartości.

1. W tablicy `'projects'` dopisz klucz `servicesHeading`:
   - en: `'Services in this project'`
   - pl: `'Usługi w tym projekcie'`
   - de: `'Leistungen in diesem Projekt'`
2. Na najwyższym poziomie pliku dodaj nową tablicę:

```php
    'nextSteps' => [
        'contact' => 'Talk to us about your project',
    ],
```

   - pl: `'Porozmawiaj z nami o swoim projekcie'`
   - de: `'Sprechen Sie mit uns über Ihr Projekt'`

Najpierw sprawdź, czy klucz `nextSteps` już nie istnieje: `grep -n "'nextSteps'" lang/*/public.php`. Jeśli istnieje — STOP, zgłoś.

`git diff --stat -- lang` ma pokazać 3 pliki i wyłącznie dodane linie.

### B6. Komponent

Wypisz wzorzec z gałęzi origin:

```bash
git show "origin/codex/commercial-delivery:resources/js/components/content/next-steps.tsx"
```

Utwórz `resources/js/components/content/next-steps.tsx` z tą treścią. **Nie przenoś pliku `next-steps.test.tsx`**: skrypt `test:ui` w `package.json` obejmuje tylko `primitives`, `pages`, `i18n` i `lib`, więc test w `components/` nigdy by się nie uruchomił, a zmiana skryptu jest zmianą konfiguracji poza zakresem. Kontrakt komponentu, który ma zostać zachowany:

- propsy: `services?: App.Data.Content.PublicRelatedLinkData[]`, `contactUrl?: string | null`;
- gdy `services` jest puste i `contactUrl` jest puste → `return null`;
- nagłówek `t('projects.servicesHeading')` i `NumberedList` (pozycje `{ id: url, title, href: url }`, `headingLevel={3}`) tylko gdy są usługi;
- `<Button variant="primary" size="lg" href={contactUrl}>{t('nextSteps.contact')}</Button>` tylko gdy jest `contactUrl`;
- całość w `Section spacing="default" container="wide"` i `Stack`.

Przed zapisem sprawdź, czy każdy użyty prop istnieje dziś w prymitywach (`grep -n "headingLevel\|href" resources/js/design-system/primitives/numbered-list.tsx`, analogicznie `button.tsx`, `section.tsx`). Jeśli prop nie istnieje — STOP, zgłoś; nie dodawaj go do prymitywu.

### B7. Ekrany

`resources/js/pages/public/projects/show.tsx`:

- import `NextSteps` z `@/components/content/next-steps`;
- dodaj `services` i `contactUrl` do destrukturyzacji propsów strony;
- wstaw `<NextSteps services={services} contactUrl={contactUrl} />` **bezpośrednio przed** `<QuoteCta />`.

`resources/js/pages/public/services/show.tsx`: import, `contactUrl` w propsach, `<NextSteps contactUrl={contactUrl} />` bezpośrednio przed `<QuoteCta />`.

Nic innego w tych plikach nie zmieniaj.

### B8. Weryfikacja i commit

```bash
make test ARGS='--filter="PublicProjectTest|PublicServiceTest|ClientManifestTest"'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check'
```

```bash
make check
```

Po `npm run check` nie oceniaj wyglądu w przeglądarce bez restartu Vite (Vitest kasuje manifest fontów).

Commit plików kroku B:

```
feat(catalog): link related services and contact from details
```

## Kryteria akceptacji

- [ ] Realizacja w języku domyślnym pokazuje tylko opublikowane usługi, w kolejności `position`, potem `id`.
- [ ] Realizacja w innym języku pokazuje tylko usługi mające tłumaczenie w tym języku, z adresem tego języka.
- [ ] `contactUrl` jest `null` bez włączonej sekcji kontaktowej w języku strony.
- [ ] `NextSteps` nie renderuje nic bez usług i bez kontaktu.
- [ ] Dwie realizacje w manifeście mogą wskazać tę samą usługę.
- [ ] Ponowny import bez pola `translations` zostawia tłumaczenia; z pustą mapą je usuwa.
- [ ] `git diff --stat origin/develop` pokazuje wyłącznie pliki z tabeli.

## Ograniczenia tego planu

- Kod nie był uruchamiany. Potwierdzone odczytem: fabryki `ServiceTranslationFactory`, stany `ofType()` i `enabled()`, kolumna `services.position`, kotwica `contact`.
- `NextSteps` nie ma testu jednostkowego (patrz B6). Jego zachowanie „nic bez danych" sprawdza się ręcznie: realizacja bez usług w języku bez sekcji kontaktowej nie pokazuje dodatkowej sekcji.
- `contactUrl` sprawdza tylko stronę główną. Sekcja kontaktowa na podstronie w trybie sekcji nie jest brana pod uwagę.
- Wygląd `NextSteps` w pięciu kompozycjach nie jest objęty testem. Wymaga oceny wizualnej człowieka (właściciel DS) — wpisz to do opisu PR.
- Relacja usługa → realizacje (lista realizacji na stronie usługi) nie wchodzi w zakres.

## Warunki zatrzymania

Zatrzymaj się i zgłoś, zamiast improwizować, gdy:

- diff importu nie nakłada się na bieżące pliki;
- brakuje fabryki, stanu fabryki, kolumny `position` albo propa prymitywu;
- `types:generate` zmienia coś poza czterema oczekiwanymi miejscami;
- `ui-contract` lub lint odrzuca `NextSteps`;
- ten sam test jest czerwony po dwóch próbach naprawy.
