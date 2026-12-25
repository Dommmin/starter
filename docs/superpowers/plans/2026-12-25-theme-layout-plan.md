# Układ strony w edytorze motywów — plan wykonania

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Klient jednym polem w prostym edytorze motywu wybiera układ całej strony, a „Zaproponuj z opisu” dobiera go do opisu.

**Architecture:** `layout` to kolejne proste ustawienie w `custom_themes.settings`, czytane przez `StoredTheme`. Tokeny kształtu i fontów układu wchodzą między tokeny bazy a wybór użytkownika. Ozdoby bazy odłącza inna wartość `data-theme` na `<html>`: motyw z wybranym układem używa własnego sluga, więc reguły `html[data-theme='glass'] …` przestają pasować, a kolory drukuje dalej blok motywu.

**Tech Stack:** Laravel 13, Pest, Inertia v3 + React, Vite, Playwright.

**Spec:** [2026-12-25-theme-layout-design.md](../specs/2026-12-25-theme-layout-design.md)

## Global Constraints

- Kolejność ważności: motyw bazowy → układ → wybór użytkownika. Własny CSS nadal ma ostatnie słowo.
- Wybrany układ wyłącza ozdoby bazy; kolory i efekt (`snow`, `bubbles`, `aurora`) zostają, także efekt bazy.
- Bez ustawienia `layout` HTML, CSS i wygląd motywu są takie jak dziś.
- Panel (`data-surface="admin"`) nigdy nie dostaje `data-direction`.
- Teksty `storefront/{slug}` dalej wybiera motyw bazowy (`baseTheme`).
- Bez migracji, nowych uprawnień, zależności, tokenów i wariantów DS. Kontrast i dostęp do edytora bez zmian.
- Teksty w `lang/{pl,en,de}/admin.php`. Komendy tylko przez `make`. Gałąź `feat/theme-layout` od `origin/develop`, w worktree.
- Układ odrzucony przez właściciela po zrzutach znika z listy edytora i AI przed scaleniem.

## Review Focus

- Motyw bazowy sam ma efekt (Ocean + układ): bąbelki nadal działają, choć ozdoby Ocean znikły. → Task 1
- Użytkownik wybiera duże zaokrąglenie przy układzie Przemysłowym, który ma na kartach wpisane `border-radius: 0`: wybór ma wygrać. → Task 1
- Gabinet nie ma własnych fontów: zostają fonty bazy, a pole fontu nie może twierdzić, że pochodzą z układu. → Task 1 i 2
- Kopia motywu, który już ma wybrany układ, zachowuje go. → Task 1
- Motyw bazowy ma własny układ (np. `forma` w demach), a użytkownik wybiera „Standardowy”: strona nie ma `data-direction` ani stylów tamtego układu na ekranie. → Task 1 i 2

---

### Task 1: Ustawienie `layout` i jego działanie na stronie

**Files:**
- Modify: `app/Themes/Stored/StoredTheme.php`, `app/Themes/Stored/ThemeSettingRules.php`, `app/Themes/Theme.php`, `app/Themes/ThemeStylesheet.php`, `app/Themes/ThemeCatalogue.php`
- Modify: `app/Data/Settings/SiteAppearanceData.php`, `app/Repositories/Settings/SiteSettingsRepository.php`, `resources/views/app.blade.php`
- Modify: `resources/css/compositions/industrial.css`, `vite.config.ts`
- Test: `tests/Feature/Themes/StoredThemeTest.php`, `tests/Feature/Themes/ThemeAssetsTest.php`, `tests/Feature/Admin/CustomThemeTest.php`

**Interfaces (Produces):**
- `StoredTheme::SETTINGS` zawiera `'layout'`; wartość to `VisualDirection::value`, także `default`.
- `Theme::documentSlug(): string` — wartość `data-theme`; domyślnie `baseSlug()`, w `StoredTheme` z ustawionym `layout` jest to `slug()`.
- `ThemeStylesheet::compositionTokens(VisualDirection $layout): array<string, string>` — te z `--font-sans`, `--font-heading`, `--radius`, `--control-radius`, które deklaruje blok `html[data-direction='…']` pliku kompozycji; `Default` daje `[]`. Plik CSS jest jedynym źródłem wartości.
- `SiteAppearanceData::$documentTheme: string`; `$baseTheme` bez zmian.

- [ ] **Step 1: Testy (czerwone)** w `StoredThemeTest.php`:

```php
test('a chosen layout replaces the shape of the base and keeps its colours', function (string $mode) {
    $base = resolvedTheme(app(ThemeRegistry::class)->find('glass'), $mode);
    $theme = storedTheme(customTheme('glass', ['layout' => 'industrial']));
    $variables = resolvedTheme($theme, $mode);
    $shape = array_flip(['--font-sans', '--font-heading', '--radius', '--control-radius']);

    expect($theme->layout())->toBe(VisualDirection::Industrial)
        ->and($variables['--radius'])->toBe('0rem')
        ->and($variables['--font-heading'])->toContain('Barlow Condensed')
        ->and(array_diff_key($variables, $shape))->toEqual(array_diff_key($base, $shape));
})->with(['light', 'dark']);

test('a font or corner chosen by the author beats the layout', function () {
    $variables = resolvedTheme(storedTheme(customTheme('glass', [
        'layout' => 'industrial', 'headingFont' => 'fraunces', 'radius' => 'large',
    ])), 'light');

    expect($variables['--font-heading'])->toBe(ThemeFont::Fraunces->stack())
        ->and($variables['--font-sans'])->toContain('IBM Plex Sans')
        ->and($variables['--radius'])->toBe('1.1rem');
});

test('a layout without fonts keeps those of the base', function () {
    $base = resolvedTheme(app(ThemeRegistry::class)->find('ocean'), 'light');
    $variables = resolvedTheme(storedTheme(customTheme('ocean', ['layout' => 'clinic'])), 'light');

    expect($variables['--font-heading'])->toBe($base['--font-heading'])
        ->and($variables['--radius'])->toBe('1rem');
});

test('a chosen layout leaves the decoration of the base and keeps its effect', function () {
    $record = customTheme('ocean', ['layout' => 'editorial']);
    activate($record);
    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toContain("data-theme=\"{$record->slug}\"")
        ->toContain('data-direction="editorial"')
        ->toContain("html[data-theme='{$record->slug}']")
        ->not->toContain("html[data-theme='ocean']")
        ->and(storedTheme($record)->effect())->toBe('bubbles')
        ->and(app(ThemeCatalogue::class)->stylesheets(storedTheme($record)))->toBe([
            'resources/css/compositions/editorial.css', 'resources/css/themes/ocean.css',
        ]);
});

test('without an effect only the layout is loaded', function () {
    $theme = storedTheme(customTheme('glass', ['layout' => 'clinic']));

    expect(app(ThemeCatalogue::class)->stylesheets($theme))->toBe(['resources/css/compositions/clinic.css']);
});
```

  Dopisz też: `layout => default` na bazie testowej z `Editorial` (wzór: `useThemeWithDirection()` w `ThemeDirectionTest.php`) nie daje `data-direction`; panel z aktywnym motywem `layout => editorial` ma `data-surface="admin"` i nie ma `data-direction`; przypadek `'unknown layout' => [['settings' => ['layout' => 'magazine']]]` w istniejącym zestawie rekordów pomijanych.
  W `CustomThemeTest.php`: zapis `layout => editorial` trafia do bazy; `'unknown layout' => [['layout' => 'magazine'], 'settings.layout']`; kopia motywu z układem ma ten sam `layout`.
  W `ThemeAssetsTest.php`: `vite.config.ts` zawiera `globSync('resources/css/compositions/*.css')`, a w żadnym pliku kompozycji reguła `[data-slot='card']` ani `[data-slot='surface'][data-radius='lg']` nie ma `border-radius: 0`.
- [ ] **Step 2:** `make test ARGS='--filter="StoredThemeTest|CustomThemeTest|ThemeAssetsTest"'` → nowe testy FAIL, dotychczasowe PASS.
- [ ] **Step 3: `StoredTheme` i reguły.** `layout` w `SETTINGS`, `parseSettings()` (`VisualDirection::tryFrom`) i `ThemeSettingRules` (`Rule::enum(VisualDirection::class)`). `layout()` zwraca ustawienie albo układ bazy. Tokeny: `withOverrides(withShape(withLayout(colors())))`, gdzie `withLayout()` dokłada `compositionTokens()` w obu trybach. Popraw komentarz klasy: układ nie zawsze pochodzi z bazy.
- [ ] **Step 4: Dokument.** `ThemeStylesheet::css()` i `data-theme` w `app.blade.php` używają `documentSlug()` / `documentTheme`. `themeVersion` liczy też `documentSlug()`.
- [ ] **Step 5: Style.** `ThemeCatalogue::stylesheets()`: gdy `documentSlug() !== baseSlug()`, zwraca plik układu (poza `Default`), a potem arkusz rysujący efekt, także gdy to arkusz bazy; w przeciwnym razie działa jak dziś. `vite.config.ts`: dodaj kompozycje do `input`. `industrial.css`: `border-radius: 0` na karcie i `surface` → `var(--radius)` (dziś ta sama wartość).
- [ ] **Step 6:** testy ze Step 2 i `--filter=Themes` → PASS. `make npm ARGS='run build'` → manifest zawiera cztery pliki kompozycji. `make composer ARGS='exec pint -- --dirty --format agent'`.
- [ ] **Step 7: Commit** `feat(themes): let a stored theme choose its layout` (tylko pliki tego zadania).

### Task 2: Pole „Układ strony” w edytorze

**Files:**
- Create: `app/Data/Admin/Themes/ThemeLayoutOptionData.php`
- Modify: `app/Data/Admin/Themes/ThemeSettingsData.php`, `ThemeOptionsData.php`, `ThemeBaseData.php`, `resources/js/types/generated.d.ts` (generator projektu)
- Modify: `resources/js/pages/admin/themes/theme-form.tsx`, `lang/{pl,en,de}/admin.php`
- Test: `tests/Feature/Admin/CustomThemeTest.php`, `resources/js/pages/admin/themes/theme-form.accessibility.test.tsx`, `server-rendering.test.tsx`, `tests/e2e/themes.spec.ts`

**Interfaces:**
- Consumes: `ThemeStylesheet::compositionTokens()`, `VisualDirection`.
- Produces: `ThemeSettingsData::$layout: ?VisualDirection`; `ThemeBaseData::$layout: VisualDirection`; `ThemeOptionsData::$layouts: list<ThemeLayoutOptionData>` bez `default`; `ThemeLayoutOptionData(VisualDirection $value, bool $setsHeadingFont, bool $setsBodyFont, bool $setsRadius)`, liczone z `compositionTokens()`.

**Teksty (`admin.themes.editor`):**

| Klucz | pl | en | de |
|---|---|---|---|
| `layout` | Układ strony | Page layout | Seitenlayout |
| `layoutHint` | Mała próbka pokazuje kolory, fonty i rogi. Cały układ zobaczysz przez „Zobacz na stronie”. | The small sample shows colours, fonts and corners. Use “See on the site” for the whole layout. | Das kleine Muster zeigt Farben, Schriften und Ecken. Das ganze Layout siehst du auf der Website. |
| `layouts.default` | Standardowy | Standard | Standard |
| `layouts.clinic` | Gabinet: łagodne rogi, spokojne nagłówki | Clinic: soft corners, calm headings | Praxis: weiche Ecken, ruhige Überschriften |
| `layouts.editorial` | Magazyn: szeryfowe nagłówki, duże zdjęcia | Magazine: serif headings, large photos | Magazin: Serifen-Überschriften, große Fotos |
| `layouts.industrial` | Przemysłowy: wersaliki, grube linie, ostre rogi | Industrial: capitals, heavy lines, sharp corners | Industrie: Großbuchstaben, starke Linien, scharfe Ecken |
| `layouts.professional` | Doradczy: spokojny, równy rytm | Advisory: calm, even rhythm | Beratung: ruhiger, gleichmäßiger Rhythmus |
| `editorialHint` | Najlepiej wygląda ze zdjęciem w sekcji otwierającej. | Looks best with a photo in the opening section. | Wirkt am besten mit einem Foto im Einstiegsbereich. |
| `asInLayout` | Z układu strony | From the page layout | Aus dem Seitenlayout |

- [ ] **Step 1: Testy interfejsu (czerwone).** Pole „Układ strony” jest pierwsze w „Kształt i dekoracja”; domyślnie „Jak w motywie Studio” i `settings.layout: null`; wybór „Magazyn” wysyła `editorial` w podglądzie, szkicu i zapisie oraz pokazuje `editorialHint`; przy `industrial` pierwsza opcja obu fontów i zaokrągleń brzmi `asInLayout`, przy `clinic` tylko zaokrągleń; „Standardowy” jest na liście tylko, gdy `base.layout !== 'default'` albo taka wartość jest już zapisana; `layoutHint` jest opisem pola (`aria-describedby`); wartość wraca z historii przeglądarki jak pozostałe pola.
- [ ] **Step 2: Test PHP (czerwony).** Props edycji: `options.layouts` ma kolejno `clinic`, `editorial`, `industrial`, `professional`; dla `clinic` `setsHeadingFont` jest `false`, a `setsRadius` `true`; `base.layout` to `default` dla Studio; zapisany `layout` wraca w `theme.settings.layout`, a wartość nieznana jako `null`.
- [ ] **Step 3:** `make npm ARGS='run test:ui'` i `make test ARGS='--filter=CustomThemeTest'` → nowe FAIL.
- [ ] **Step 4: Implementacja.** Dane, regeneracja typów, `layout` na początku `CHOICES`, teksty. `layoutHint` (i `editorialHint` przy Magazynie) idzie do istniejącego `description` w `SelectField`; DS bez zmian.
- [ ] **Step 5:** komendy ze Step 3 oraz `make npm ARGS='run types:check'` i lint → PASS.
- [ ] **Step 6: E2E.** W istniejącej podróży `themes.spec.ts`: wybierz „Magazine…”, po „See on the site” `<html>` ma `data-direction="editorial"`, po powrocie pole trzyma wartość, po zapisie i publikacji gość widzi `data-direction="editorial"`, a strona panelu nie ma tego atrybutu. Sprzątanie bez zmian. Wynik rozstrzyga CI, jeśli lokalnie się nie da; raport ma to powiedzieć.
- [ ] **Step 7: Commit** `feat(themes): add the page layout field to the theme editor`.

### Task 3: Układ w „Zaproponuj z opisu”

**Files:**
- Modify: `app/Ai/Agents/ThemeProposalAgent.php`, `app/Providers/AssistantChatE2eFakeProvider.php`
- Test: `tests/Feature/Assistant/ProposeThemeTest.php`, `tests/Feature/Admin/AssistantThemeProposalTest.php`

**Interfaces:** Consumes `ThemeSettingRules` z Task 1; `ProposeTheme::settings()` bierze `layout` bez zmian w kodzie.

- [ ] **Step 1: Testy (czerwone).** `proposedDraft(['layout' => 'editorial'])->settings['layout']` to `editorial`; `'base'`, `'magazine'` i `['editorial']` nie zostawiają klucza `layout`; schemat agenta ma `layout` z listą `base`, `clinic`, `editorial`, `industrial`, `professional`; instrukcja wymienia każdy z czterech układów.
- [ ] **Step 2:** `make test ARGS='--filter="ProposeThemeTest|AssistantThemeProposalTest"'` → FAIL.
- [ ] **Step 3: Implementacja.** `layout` w schemacie (`$choice`), w atrapie E2E `AS_IN_BASE`. Zdanie o motywie bazowym mówi odtąd, że wybiera on dekorację, a nie układ. Dopisz do instrukcji:

```text
The layout changes the whole page: clinic is calm with soft corners, for health and care; editorial is a magazine with serif headings and large photos, for food, travel and culture; industrial has narrow capitals and heavy lines, for construction and workshops; professional is even and restrained, for law, finance and advice.
A layout brings its own fonts and corners, and switches off the decoration of the chosen theme. Keep fonts and radius at "base" unless the description asks for something else. Use "base" for the layout when none fits.
```

- [ ] **Step 4:** testy ze Step 2 → PASS. Próba na prawdziwym modelu tylko na osobne polecenie właściciela.
- [ ] **Step 5: Commit** `feat(assistant): let theme proposals choose a page layout`.

### Task 4: Zrzuty, dokumentacja i PR

**Files:**
- Modify: `docs/foundation/05-design-system-and-frontend.md` (ADR-029: źródło `layout`, `documentSlug()`, ładowanie kompozycji), `docs/foundation/13-component-registry.md`
- Commit: spec i ten plan

- [ ] **Step 1: Zrzuty na danych syntetycznych.** 4 układy × Studio i Glass × strona główna, usługi, szczegóły realizacji × 1440 i 390 px × jasny i ciemny. Do tego Ocean + Magazyn (efekt) i Przemysłowy z dużym zaokrągleniem.
- [ ] **Step 2: Obejrzyj każdy zrzut.** Szukaj: poziomego przewijania, nakładania, nieczytelnego tekstu, śladów ozdób bazy. Błąd połączenia układu z motywem popraw w tym PR, z testem, gdy zmienia zachowanie. Zmiana projektu układu jest poza zakresem: opisz ją właścicielowi.
- [ ] **Step 3: Pełne kontrole:** `make check`, `make test-mysql`, `make test-pgsql`.
- [ ] **Step 4: Dokumentacja i commit** `docs(themes): describe layouts chosen in the panel`.
- [ ] **Step 5: Review całej gałęzi** przez jednego niezależnego recenzenta, najwyżej 2 rundy.
- [ ] **Step 6: Szkic PR do `develop`** z opisem cofnięcia (starszy kod pominie motyw z układem, strona wróci do `APP_THEME` lub `studio`) i zestawem zrzutów dla właściciela. **PR zostaje szkicem, dopóki właściciel nie oceni czterech układów.** Odrzucony układ usuń z `ThemeOptionsData`, `ThemeSettingRules` i agenta.
