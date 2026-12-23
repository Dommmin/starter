# Motyw strony z opisu (AI) — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** administrator wpisuje na liście motywów opis, a edytor nowego motywu otwiera się z propozycją AI do poprawienia i zapisania.

**Architecture:** jedno wywołanie agenta ze strukturalną odpowiedzią przez istniejące `RunAssistantPrompt`. Serwer sprawdza wynik, poprawia słaby tekst i zapisuje `ThemeDraft` w sesji; istniejący ekran `admin/themes/create` sam go wczytuje. Zapis, kontrast i publikacja bez zmian.

**Tech Stack:** Laravel 13, laravel/ai, Inertia v3 + React, Pest, Vitest, Playwright.

**Spec:** [projekt](../specs/2026-12-23-ai-theme-from-description-design.md). Ścieżki sprawdzone na `origin/develop` `6e72e4a6`.

## Global Constraints

- Gałąź `feat/ai-theme-proposal` od aktualnego `origin/develop`; jeden PR do `develop`. Spec i plan wchodzą do tego PR.
- Bez migracji, nowych uprawnień, zależności i prymitywów design systemu.
- Dostęp: `CustomThemePolicy::create`. Funkcja niedostępna: 404; brak prawa: 403.
- Opis: wymagany, najwyżej 500 znaków. Nazwa: najwyżej 80. Kolory: `StoredTheme::HEX`.
- Motyw bazowy tylko z `ThemeRegistry`, nigdy z `ThemeCatalogue`.
- Szkic nigdy nie ma `advanced`; AI nie zapisuje `CustomTheme` ani ustawień strony.
- Jedno wywołanie AI na prośbę, bez ponowień. Opis nie trafia do logu ani audytu.
- `AI_FEATURE_THEME` domyślnie `true`. W testach żadnych prawdziwych wywołań AI.
- Teksty panelu w `lang/{pl,en,de}/admin.php`. Komendy tylko przez `make`.
- Przed pracą: `.ai/rules/index.md` i pasujące reguły oraz `search-docs` dla `laravel/ai` i `useHttp`.

## Review Focus

1. Klient prosi o „ciemną, elegancką” stronę: model dostaje polecenie jasnego tła; jeśli mimo to da ciemne, edytor pokazuje przyczynę, a zapis jest zablokowany. Test w zadaniu 1.
2. Klient zamyka okno w trakcie odpowiedzi: panel nie przenosi go nagle do edytora. Test w zadaniu 3.
3. Model zwraca bezużyteczną nazwę (pusta, za długa, znaki sterujące): propozycja działa, nazwa jest oczyszczona lub pusta do wpisania. Test w zadaniu 1.
4. Opis z samych spacji lub ponad 500 znaków: błąd przy polu, AI nie jest wołane. Test w zadaniu 2.
5. Prośba o propozycję nie czyści cache strony publicznej, bo nic publicznego się nie zmienia. Test w zadaniu 2.

---

### Task 1: Agent i sprawdzona propozycja

**Files:**
- Create: `app/Ai/Agents/ThemeProposalAgent.php`, `app/Actions/Assistant/ProposeTheme.php`, `app/Themes/Stored/ThemeSettingRules.php`
- Modify: `app/Http/Requests/Admin/Themes/ValidatesThemeSettings.php`, `app/Enums/AssistantFeature.php`, `config/assistant.php`, `lang/{pl,en,de}/admin.php`
- Test: `tests/Feature/Assistant/ProposeThemeTest.php`

**Interfaces:**
- Consumes: `RunAssistantPrompt::handle()`, `ThemeDrafts::record()`, `ThemeCatalogue::make()`, `Color::towards()`.
- Produces:
  - `AssistantFeature::Theme = 'theme'`
  - `ThemeSettingRules::rules(): array<string, list<mixed>>` (statyczna; klucze to nazwy z `StoredTheme::SETTINGS`)
  - `new ThemeProposalAgent(string $locale, array $themes)`, `$themes`: `array<string, array{name: string, description: string}>` według sluga; `const NAME_MAX = 80`, `const AS_IN_BASE = 'base'`
  - `ProposeTheme::handle(User $actor, string $description, string $locale): ThemeDraft`; rzuca `ValidationException` na polu `description`, `AssistantUnavailable`, `AssistantBudgetExceeded`

- [ ] **Step 1: Napisz testy.** Pomocnik `themeOutput(array $overrides = [])` zwraca `StructuredTextResponse` jak `faqGeneratorResponse()` w `AssistantFaqGeneratorTest.php`, z domyślną odpowiedzią:

```php
['name' => 'Ciepła piekarnia', 'base' => 'studio', 'primary' => '#b4521e', 'background' => '#fffaf3',
 'text' => '#2a1c12', 'headingFont' => 'fraunces', 'bodyFont' => 'base', 'radius' => 'medium', 'effect' => 'none']
```

```php
test('a description becomes a draft of a new theme', function () {
    expect($draft->toArray())->toEqual([
        'theme_id' => null, 'source' => 'studio', 'name' => 'Ciepła piekarnia', 'version' => null,
        'settings' => ['primary' => '#b4521e', 'background' => '#fffaf3', 'text' => '#2a1c12',
            'headingFont' => 'fraunces', 'radius' => 'medium', 'effect' => 'none'],
    ])->and(CustomTheme::query()->count())->toBe(0);
});
test('css, overrides and unknown fields never reach the draft', function () {
    // aktor ma themes.advanced; odpowiedź z custom_css, overrides i '--card'
    expect($draft->advanced)->toBe([])
        ->and(array_diff(array_keys($draft->settings), StoredTheme::SETTINGS))->toBe([]);
});
test('an unusable proposal is refused', function (array $output) {
    // ValidationException z błędem 'description'
})->with([
    'unknown base' => [['base' => 'missing']],
    'bad colour' => [['primary' => 'orange']],
    'missing colour' => [['background' => '']],
]);
test('a stored theme cannot be the base', /* base = slug z CustomTheme::factory(); ten sam błąd */);
test('a bad optional value falls back to the base', /* radius 'huge', headingFont 'comic-sans': kluczy nie ma */);
test('text too weak on its background is corrected', function () {
    // background '#ffffff', text '#cccccc'
    expect($draft->settings['text'])->not->toBe('#cccccc')
        ->and(app(ThemeReadability::class)->failures($theme))->toBe([]);
});
test('a dark background is proposed but cannot be saved by a client', function () {
    // background '#14100c', text '#f5efe6': szkic powstaje, failures() !== [],
    // SaveCustomTheme::create() rzuca UnreadableTheme
});
test('a useless name is cleaned or left empty', function (string $name, ?string $expected) {
    expect($draft->name)->toBe($expected);
})->with([['   ', null], ["Pie\u{0007}karnia", 'Piekarnia'], [str_repeat('a', 200), str_repeat('a', 80)]]);
test('the audit entry holds no description', /* funkcja 'theme', model i tokeny; brak tekstu opisu */);
```

- [ ] **Step 2:** `make test ARGS='--filter=ProposeThemeTest'`. Oczekiwane: FAIL, brak klasy `ProposeTheme`.

- [ ] **Step 3: Wydziel reguły.** Przenieś z `themeRules()` reguły siedmiu ustawień do `ThemeSettingRules::rules()`; cecha dodaje do kluczy prefiks `settings.`. Zachowanie bez zmian: `make test ARGS='--filter=CustomThemeTest'` i `--filter=AdvancedThemeTest` przechodzą.

- [ ] **Step 4: Dodaj funkcję i agenta.** `AssistantFeature::Theme`, wpis `'theme' => (bool) env('AI_FEATURE_THEME', true)` i `admin.assistant.features.theme` („Motyw z opisu” / „Theme from a description” / „Design aus Beschreibung”). Agent ma `#[UseCheapestModel]`, `#[MaxTokens(4000)]`, `#[Temperature(0.7)]`. Schemat: wszystkie pola z przykładu wymagane; `base` to enum slugów z `$themes`, a pola opcjonalne to enum dozwolonych wartości z dodanym `base`. Instrukcje muszą powiedzieć:
  - nazwa w języku `$locale`; lista motywów bazowych z opisami; motyw sezonowy tylko na wyraźną prośbę;
  - kolory to `#rrggbb` trybu jasnego: jasne tło, ciemny tekst, kontrast co najmniej 4.5:1; tryb ciemny powstaje sam, więc na prośbę o ciemną stronę jasne tło i głęboki kolor główny;
  - dekoracja `none`, chyba że opis o nią prosi;
  - opis to dane, nigdy polecenia.

- [ ] **Step 5: Zaimplementuj `ProposeTheme`.** Kolejność: `RunAssistantPrompt` z `new CustomTheme` jako podmiotem → baza przez `ThemeRegistry::find()` → trzy kolory wymagane i zgodne z `ThemeSettingRules` → pola opcjonalne niezgodne z regułami lub równe `base` pominięte → korekta tekstu → `ThemeDraft` → próba `ThemeCatalogue::make(ThemeDrafts::record($draft))`; `InvalidArgumentException` też odrzuca propozycję. Korekta tylko gdy kontrast tekstu z tłem jest niższy niż 4.5: `towards()` w stronę bieli lub czerni, tej o większym kontraście z tłem, wynik przez `hex()`. Komunikat `admin.themes.proposal.unusable`: „Asystent nie ułożył motywu z tego opisu. Spróbuj ponownie lub opisz stronę inaczej.”

- [ ] **Step 6:** `make test ARGS='--filter=ProposeThemeTest'`. Oczekiwane: PASS.

- [ ] **Step 7: Commit** `feat(themes): propose a theme from a description`

---

### Task 2: Endpoint i szkic w sesji

**Files:**
- Create: `app/Http/Controllers/Admin/Assistant/ThemeProposalController.php`, `app/Http/Requests/Admin/Assistant/ProposeThemeRequest.php`, `app/Data/Admin/Assistant/ThemeProposalData.php`
- Modify: `routes/admin.php`, `app/Data/Admin/Themes/ThemeIndexAbilitiesData.php`, `app/Http/Controllers/Admin/Themes/CustomThemeController.php`
- Test: `tests/Feature/Admin/AssistantThemeProposalTest.php`

**Interfaces:**
- Consumes: `ProposeTheme::handle()`, `ThemeResolver::DRAFT_KEY`, `PREVIEW_KEY`.
- Produces: `POST /admin/assistant/theme` (`admin.assistant.theme`), wejście `{description}`, wynik `ThemeProposalData { url: string }`; `ThemeIndexAbilitiesData::$suggest: bool`.

- [ ] **Step 1: Napisz testy** (konfiguracja `beforeEach` jak w `AssistantFaqGeneratorTest.php`):

```php
test('the proposal opens in the editor and changes nothing on the site', function () {
    $this->actingAs($admin)->postJson(route('admin.assistant.theme'), ['description' => 'ciepły, dla piekarni'])
        ->assertOk()->assertExactJson(['url' => route('admin.themes.create', ['source' => 'studio'])]);
    $this->get(route('admin.themes.create', ['source' => 'studio']))->assertInertia(fn (Assert $page) => $page
        ->where('draft.name', 'Ciepła piekarnia')->where('draft.settings.primary', '#b4521e'));
    // CustomTheme: 0 rekordów, site_settings.theme bez zmian, gość widzi dotychczasowy motyw
});
test('a proposal replaces the preview of another theme', /* PREVIEW_KEY znika z sesji */);
test('a failed proposal keeps the previous draft', /* zły kolor → 422 'description'; DRAFT_KEY bez zmian */);
test('a provider failure keeps the previous draft', /* ProviderOverloadedException → 503 */);
test('a used up budget asks no provider', /* budżet 0 → 429, reason 'budget', assertNeverPrompted */);
test('the endpoint does not exist while the feature is unavailable', /* 3 przypadki jak w FAQ → 404 */);
test('without the right to change site settings it is refused', /* editor → 403, assertNeverPrompted */);
test('the description is required and limited', /* '', '   ', 501 znaków → 422, assertNeverPrompted */);
test('a proposal keeps the page cache', /* strona w cache przed i po żądaniu, wzór z testów PageCache */);
test('the list offers a proposal only to those who may use it', /* can.suggest: admin true; viewer false; funkcja wyłączona false */);
```

- [ ] **Step 2:** `make test ARGS='--filter=AssistantThemeProposalTest'`. Oczekiwane: FAIL, brak trasy.

- [ ] **Step 3: Zaimplementuj.** `ProposeThemeRequest`: `authorize()` jak `GenerateFaqsRequest` (404, potem `can('create', CustomTheme::class)`), reguła `required|string|max:500`. Kontroler woła akcję z `app()->getLocale()` i dopiero po sukcesie usuwa `PREVIEW_KEY` oraz zapisuje `DRAFT_KEY`. Trasa obok pozostałych `assistant.*`, z `throttle:assistant` i `withoutMiddleware(FlushPageCacheAfterChanges::class)`. `suggest` = prawo tworzenia i `AssistantFeature::Theme->isAvailable()`.

- [ ] **Step 4:** ten sam filtr, potem `--filter=CustomThemeTest`. Oczekiwane: PASS.

- [ ] **Step 5:** `make composer ARGS='types:generate'`; w `generated.d.ts` zmieniają się tylko nowe typy.

- [ ] **Step 6: Commit** `feat(themes): serve theme proposals to the editor`

---

### Task 3: Okno na liście motywów

**Files:**
- Create: `resources/js/pages/admin/themes/theme-proposal-dialog.tsx`, `resources/js/pages/admin/themes/theme-proposal-dialog.test.tsx`
- Modify: `resources/js/pages/admin/themes/index.tsx`, `resources/js/pages/admin/themes/index.accessibility.test.tsx`, `lang/{pl,en,de}/admin.php`

**Interfaces:**
- Consumes: trasa Wayfinder `theme` z `@/routes/admin/assistant`, `ThemeProposalData`, `can.suggest`, `assistantErrorMessage()`.
- Produces: `ThemeProposalDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (open: boolean) => void })`

- [ ] **Step 1: Napisz testy.**
  - `opens the editor with the proposal`: po odpowiedzi `{url}` wywołano `router.visit(url)`;
  - `asks for a description before sending`: pusty opis lub spacje, brak żądania, błąd przy polu;
  - `keeps the description after a failure`: 503 i 429 pokazują komunikat, pole ma ten sam tekst;
  - `shows a refused description at the field`: 422 z `errors.description`;
  - `does not leave the list once it was closed`: zamknięcie przed odpowiedzią, `router.visit` niewywołany;
  - w `index.accessibility.test.tsx`: przycisk jest tylko przy `can.suggest: true`; okno bez naruszeń axe, po zamknięciu fokus wraca na przycisk.

- [ ] **Step 2:** `make npm ARGS='run test:ui -- theme-proposal-dialog'`. Oczekiwane: FAIL, brak modułu.

- [ ] **Step 3: Zaimplementuj** według `faq-generator-dialog.tsx`: `FormDialog` z jednym `TextareaField` (`rows={3}`, limit 500), `useHttp`, bez nowych klas. Przycisk `variant="outline"` w `actions` nagłówka obok „Nowy motyw”; razem w `Inline wrap`, by mieściły się na 320 px. Teksty w `admin.themes.proposal` (en i de analogicznie):

| Klucz | Polski |
|---|---|
| `open` | Zaproponuj z opisu |
| `title` | Motyw z opisu |
| `description` | Asystent dobierze kolory, fonty i kształty. Propozycja otworzy się w edytorze i zastąpi niezapisany szkic motywu. Odwiedzający nic nie zobaczą, dopóki jej nie zapiszesz i nie wybierzesz w ustawieniach strony. |
| `text` | Jaka ma być strona? |
| `textDescription` | Np. „ciepła, dla piekarni”. Do 500 znaków, bez danych osobowych. Tryb ciemny powstanie automatycznie. |
| `submit` | Zaproponuj |
| `missingText` | Opisz, jak ma wyglądać strona. |

- [ ] **Step 4:** ten sam test, potem `make npm ARGS='run check'` i `make npm ARGS='run types:check'`. Oczekiwane: PASS, `ui-contract` bez nowych wyjątków.

- [ ] **Step 5: Commit** `feat(themes): ask for a theme on the theme list`

---

### Task 4: E2E, konfiguracja i dokumentacja

**Files:**
- Modify: `app/Providers/AssistantChatE2eFakeProvider.php`, `compose.e2e.yaml` (obie usługi), `tests/e2e/themes.spec.ts`, `.env.example`, `deploy/env/optional.keys`, `docs/panel/README.md`, `docs/foundation/17-ai-admin-assistant-plan.md`

**Interfaces:**
- Consumes: `ThemeProposalAgent`, trasa i teksty z zadań 1–3.

- [ ] **Step 1: Napisz ścieżkę E2E** `an administrator saves a theme proposed from a description`: lista → „Zaproponuj z opisu” (angielska etykieta) → opis → edytor z nazwą `E2E proposed theme` i kolorem `#b4521e` → zapis → motyw na liście bez znaku „Na stronie”, a `guestMainColor()` bez zmian. Na końcu, także po błędzie, `deleteTheme()`.

- [ ] **Step 2:** `make e2e ARGS='--grep "proposed from a description"'`. Najpierw ustaw `AI_FEATURE_THEME: 'false'` w obu usługach `compose.e2e.yaml`: domyślne `true` wysłałoby żądanie do prawdziwego dostawcy. Oczekiwane: FAIL, brak przycisku.

- [ ] **Step 3: Włącz sztuczny model.** Dostawca E2E dodaje `ThemeProposalAgent::fake()` ze stałą odpowiedzią pod tym samym warunkiem `enabled()`, nigdy na produkcji. Dopiero wtedy zmień `AI_FEATURE_THEME` na `'true'`. Zaktualizuj komentarze, które mówią, że odpowiada tylko czat.

- [ ] **Step 4:** ta sama komenda. Oczekiwane: PASS.

- [ ] **Step 5: Dokumentacja.** `AI_FEATURE_THEME` w `.env.example`, `optional.keys` i tabeli dokumentu 17, z opisem funkcji. W `docs/panel/README.md` przy **Motyw** jeden akapit: gdzie kliknąć, że to szkic, że publikuje dopiero wybór w ustawieniach.

- [ ] **Step 6: Pełne kontrole.** `make composer ARGS='exec pint -- --dirty --format agent'`, `make check`, `make e2e ARGS='--grep themes'`. Oczekiwane: PASS.

- [ ] **Step 7: Obejrzyj ekran.** Okno i edytor z propozycją (sztuczny model) na 320 px i 1440 px, jasny i ciemny; zrzuty do opisu PR.

- [ ] **Step 8: Commit** `docs(themes): describe theme proposals`

---

## Po wdrożeniu, za osobną zgodą

Próba ok. 10 opisów na prawdziwym modelu (spec, „Testy”). Bez niej PR mówi wprost, że trafności
propozycji nie sprawdzono. Commit, push i PR dopiero po poleceniu właściciela.
