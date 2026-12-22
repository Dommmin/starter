# M3: Własne motywy — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** w panelu powstaje własny motyw: klient zmienia kilka ustawień, a konto z `themes.advanced` wszystkie kolory i własny CSS.

**Architecture:** własny motyw to wiersz `custom_themes` z różnicami względem motywu z kodu. `StoredTheme` dziedziczy po `Theme`, więc generator CSS, walidator i podgląd działają wspólnie. Dekoracje i układ pochodzą z motywu bazowego.

**Tech Stack:** Laravel 13, Inertia v3 + React, spatie/laravel-permission, Pest, Vitest.

**Spec:** [projekt własnych motywów](../specs/2026-12-22-custom-themes-design.md). Wymaga scalonych [M1](2026-12-22-m1-admin-menu-plan.md) i [M2](2026-12-22-m2-roles-plan.md).

## Wymagana zgoda właściciela

1. Tabela `custom_themes` (migracja addytywna).
2. Uprawnienie `themes.advanced` poza wszystkimi rolami, także `admin`, nadawane tylko komendą.
3. Dwa prymitywy design systemu: `ColorField` i `CodeField`.

## Global Constraints

- Dwa PR-y: zadania 1–4 (`feat/custom-themes`) i 5–6 (`feat/custom-themes-advanced`).
- Bez nowych zależności; `CodeField` to pole tekstowe z krojem o stałej szerokości, bez edytora kodu.
- Kontrast: tekst 4.5:1, krawędzie pól i fokus 3:1, w trybie jasnym i ciemnym.
- Własny CSS: najwyżej 50 000 znaków; zabronione `<`, `\`, `@import`, `url(`, `image-set(`, `src(`, `expression(`, `javascript:`.
- CSP bez zmian: style z nonce, żadnego `unsafe-inline`.
- Panel administracyjny nigdy nie zmienia wyglądu.
- Fonty tylko z tych, które `vite.config.ts` już hostuje: Inter, Space Grotesk, Fraunces, Barlow Condensed, IBM Plex Sans, Manrope.

## Review Focus

1. Zapisany motyw przestaje być poprawny po aktualizacji startera (usunięty motyw bazowy lub token): strona działa na motywie zastępczym, a błąd trafia do logu. Test w zadaniu 2.
2. Przejście z panelu na stronę i z powrotem bez przeładowania: własny CSS działa tylko na stronie. Test w zadaniu 6.
3. Klient zapisuje motyw, w którym są zaawansowane kolory i CSS: zostają bez zmian. Test w zadaniu 5.
4. Klient ręcznie wysyła `custom_css` lub `overrides`: błąd walidacji, nic się nie zapisuje. Test w zadaniu 5.
5. Zmiana kolorów aktywnego motywu bez zmiany nazwy: otwarte karty i cache stron dostają nową wersję. Test w zadaniu 2.

---

### Task 1: Kolor, kontrast i paleta

**Files:**
- Create: `app/Themes/Color.php`, `app/Themes/ThemeContrast.php`, `app/Themes/ThemePalette.php`
- Modify: `tests/Feature/Themes/ThemeContrastTest.php` (używa `ThemeContrast` zamiast własnej matematyki; pary i progi bez zmian)
- Test: `tests/Unit/Themes/ColorTest.php`, `tests/Unit/Themes/ThemePaletteTest.php`

**Interfaces:**
- Produces:
  - `Color::parse(string $css): Color` (hex i `oklch()`), `->hex(): string`, `->css(): string` (`oklch(L C H)`), `->luminance(): float`, `->contrast(Color $other): float`, `->mix(Color $other, float $share): Color`, `->towards(Color $target, Color $against, float $minimum): Color` (najmniejsza zmiana jasności, która daje kontrast)
  - `ThemeContrast::failures(array $variables): list<array{front: string, back: string, ratio: float, minimum: float}>`
  - `ThemePalette::derive(Color $primary, Color $background, Color $text): array{light: array<string, string>, dark: array<string, string>}`

- [ ] **Step 1: Testy**

```php
expect(Color::parse('#ffffff')->contrast(Color::parse('#000000')))->toEqualWithDelta(21.0, 0.01);
expect(Color::parse('#3366cc')->hex())->toBe('#3366cc');

test('a derived palette keeps AA for any brand colour', function (string $primary) {
    // białe tło i tekst #1a1a1a, jasny i ciemny: ThemeContrast::failures() === []
})->with(['#ffd400', '#00ff88', '#0a0a0a', '#ffffff', '#d4145a', '#1e40af']);

test('text too close to the background is reported', function () {
    // tło #ffffff, tekst #bbbbbb → błąd pary --foreground / --background
});
```

- [ ] **Step 2:** `make test ARGS='--filter=Themes'` → FAIL.
- [ ] **Step 3: Implementacja palety.**

| Token (jasny) | Reguła |
|---|---|
| `background`, `foreground`, `primary` | wprost z wyboru |
| `card`, `popover` | tło; ich `*-foreground` = tekst |
| `secondary`, `muted` | tło + 4% tekstu |
| `accent` | tło + 12% koloru głównego |
| `border` | tło + 12% tekstu |
| `input`, `ring` | tekst+tło / kolor główny, dociągnięte do 3:1 na tle |
| `muted-foreground` | tekst + 35% tła, dociągnięty do 4.5:1 na `muted` |
| `brand-text` | kolor główny dociągnięty do 4.5:1 na tle |
| `*-foreground` na `primary`, `accent`, `secondary` | biel, czerń lub tekst: wyższy kontrast |

Tryb ciemny: tło `oklch(0.19 c h)`, gdzie `h` to odcień koloru głównego, a `c` jego nasycenie × 0.25, najwyżej 0.03; tekst `oklch(0.95 0.01 h)`; kolor główny z jasnością co najmniej 0.72. Reszta tymi samymi regułami. `chart-*` i `destructive` zostają z motywu bazowego.
- [ ] **Step 4:** Testy, także dotychczasowy test kontrastu gotowych motywów → PASS; commit `feat(themes): derive an accessible palette`.

### Task 2: Motywy z bazy

**Files:**
- Create: migracja i model `CustomTheme` z factory, `app/Themes/Stored/StoredTheme.php`, `app/Themes/ThemeCatalogue.php`, `app/Enums/ThemeFont.php`
- Modify: `Theme.php`, `ThemeStylesheet.php`, `ThemeResolver.php`, `SiteSettingsRepository.php`, `SiteAppearanceData.php`, `HandleInertiaRequests.php`, `UpdateSiteSettingsRequest.php`, `SiteSettingsController.php`, `ThemePreviewController.php`
- Test: `tests/Feature/Themes/StoredThemeTest.php`

**Interfaces:**
- Consumes: `ThemePalette`, `Color`.
- Produces:
  - tabela `custom_themes`: `id`, `slug` (unikalny), `name`, `base_theme`, `settings` (json), `overrides` (json, nullable), `custom_css` (text, nullable), `updated_by` (nullable FK, `nullOnDelete`), daty
  - `settings`: `{primary?: hex, background?: hex, text?: hex, headingFont?: ThemeFont, bodyFont?: ThemeFont, radius?: 'none'|'small'|'medium'|'large', effect?: 'none'|'snow'|'bubbles'|'aurora'}`; brak klucza = jak w motywie bazowym
  - `overrides`: `{light: array<token, kolor>, dark: array<token, kolor>}`
  - `StoredTheme(CustomTheme $record, Theme $base)`: tokeny = baza → paleta (gdy zmieniono którykolwiek kolor) → ustawienia → `overrides`
  - `Theme::baseSlug(): string` (domyślnie `slug()`; w `StoredTheme` motyw bazowy)
  - `ThemeCatalogue::all()`, `find(?string $slug): ?Theme` — motywy z kodu i z bazy; `ThemeRegistry` zostaje wyłącznie dla kodu, bo testy ładują go bez bazy
  - slug własnego motywu: `custom-{losowe 8 znaków a-z0-9}`, niezmienny

- [ ] **Step 1: Testy**
  - `an untouched copy looks like its base` → `resolved()` kopii `ocean` równe `ocean` w obu trybach
  - `the document keeps the decoration of the base` → `data-theme="ocean"`, arkusz `ocean.css`, teksty `storefront/ocean`, tokeny kopii w `<style>`
  - `a broken stored theme falls back and is reported` dla nieistniejącego motywu bazowego i nieznanego tokenu → strona 200, `studio`
  - `changing the active theme refreshes open pages and the page cache` → wersja Inertii inna, `ResponseCache` wyczyszczony
  - `a stored theme can be chosen in the site settings`
  - `the admin surface keeps its look`
- [ ] **Step 2:** `make test ARGS='--filter=StoredThemeTest'` → FAIL.
- [ ] **Step 3: Implementacja.** Selektory CSS strony, dekoracja i tłumaczenia używają `baseSlug()`; karty próbek i wybór w ustawieniach używają `slug()`. Do wersji Inertii dodaj skrót CSS motywu. Rekordy trzymaj w cache `custom-themes.v1` jako zwykłe tablice, czyszczonym po zatwierdzeniu zapisu. Cache stron czyści istniejący mechanizm przy zapisie modelu.
- [ ] **Step 4:** Testy, także dotychczasowe `tests/Feature/Themes` → PASS; commit `feat(themes): load themes from the database`.

### Task 3: Zapis, kopia, podgląd i usuwanie

**Files:**
- Create: `app/Actions/Themes/{SaveCustomTheme,DeleteCustomTheme}.php`, `app/Policies/CustomThemePolicy.php`, `app/Http/Controllers/Admin/Themes/CustomThemeController.php`, `app/Http/Controllers/Admin/Themes/ThemeDraftController.php`, `app/Http/Requests/Admin/Themes/SaveCustomThemeRequest.php`, `app/Data/Admin/Themes/*`
- Modify: `routes/admin.php`, `AdminMenu.php`, `AuditAction.php`, `ThemeResolver.php`
- Test: `tests/Feature/Admin/CustomThemeTest.php`

**Interfaces:**
- Produces:
  - trasy `admin.themes.{index,create,store,edit,update,destroy}` oraz `admin.themes.draft.{preview,store}`; `index` z `->can('viewAny', CustomTheme::class)`; parametr rekordu z `whereNumber`, bo `DELETE /themes/preview` już istnieje
  - `POST admin.themes.draft.preview` → `{css: string, failures: [...]}` dla podglądu na żywo; niczego nie zapisuje
  - `POST admin.themes.draft.store` → szkic w sesji (`theme_draft`) i przejście na stronę główną; `ThemeResolver::preview` zwraca szkic, dopóki użytkownik ma `update`
  - audyt `theme.created`, `theme.updated`, `theme.deleted`
  - policy: `viewAny` = `site_settings.view`, zapis i usuwanie = `site_settings.update`

- [ ] **Step 1: Testy**
  - `an administrator copies a theme and changes its colours`
  - `poor contrast blocks saving` → błąd `contrast` z nazwami pary, rekord bez zmian
  - `a draft is visible only in the session of its author`
  - `the active theme cannot be deleted`
  - `a stale form is rejected` → błąd `conflict`
  - `editors get 403`
  - `invalid colours, fonts and effects are rejected`
- [ ] **Step 2:** `make test ARGS='--filter=CustomThemeTest'` → FAIL.
- [ ] **Step 3:** Implementacja; w menu `themes` w grupie `website`, ikona `palette`.
- [ ] **Step 4:** Testy i `AdminMenuTest` → PASS; commit `feat(themes): manage custom themes`.

### Task 4: Prosty edytor

**Files:**
- Create: `resources/js/design-system/primitives/color-field.tsx` z testem dostępności, `resources/js/pages/admin/themes/{index,create,edit,theme-form,theme-live-preview}.tsx`
- Modify: `theme-picker.tsx` (nazwy z serwera, link do edytora), rejestr komponentów `docs/foundation/13-component-registry.md`, `lang/{en,pl,de}/admin.php`
- Test: `theme-form.accessibility.test.tsx`

**Interfaces:**
- Consumes: trasy z Task 3.
- Produces: `ColorField({ label, name, value, onChange, error, hint, disabled })` — natywny próbnik i pole hex połączone jedną etykietą.

```
Nazwa [ Piekarnia ]   Na bazie: Studio        | Podgląd  (Jasny) (Ciemny)
Kolor główny [■ #b4521e]                      |  +------------------------+
Tło          [■ #fffaf3]                      |  | Nagłówek               |
Tekst        [■ #2a1c12]                      |  | Tekst i [ Przycisk ]   |
Font nagłówków [Fraunces v]  Tekstu [Inter v] |  +------------------------+
Zaokrąglenia ( ) brak (•) małe ( ) duże       | ✓ Tekst jest czytelny
Dekoracja    [ Brak v ]                       |
[ Zobacz na stronie ]  [ Zapisz ]             |
```

- [ ] **Step 1: Testy**
  - `updates the preview after a colour change` (jedno żądanie 200 ms po ostatniej zmianie)
  - `names the unreadable pair in plain words and blocks saving`
  - `accepts a typed hex value and announces an invalid one`
  - `warns that saving the active theme publishes it`
  - axe bez naruszeń; układ jednokolumnowy przy 320 px
- [ ] **Step 2:** → FAIL.
- [ ] **Step 3: Implementacja.** Podgląd dostaje CSS przez `document.adoptedStyleSheets` (obecne `style-src` nie dopuszcza `blob:` i tak zostaje). Komunikat kontrastu mówi, co zrobić („Przyciemnij tekst albo rozjaśnij tło”), nie podaje nazw tokenów.
- [ ] **Step 4:** Testy → PASS; zrzuty przez pętlę `design-craft`; commit `feat(themes): add the theme editor`.
- [ ] **Step 5:** `make test`, `make check`, `make e2e`; pierwszy PR.

### Task 5: Uprawnienie i pełny tryb

**Files:**
- Create: `app/Console/Commands/UserPermissionCommand.php`, `resources/js/design-system/primitives/code-field.tsx`, `resources/js/pages/admin/themes/advanced-fields.tsx`
- Modify: `Permission.php`, `UserRole.php`, `PermissionCatalog.php`, `SaveCustomThemeRequest.php`, `SaveCustomTheme.php`, `CustomThemePolicy.php`
- Test: `tests/Feature/Themes/AdvancedThemeTest.php`, `tests/Feature/Console/UserPermissionCommandTest.php`, `PermissionMatrixTest.php`

**Interfaces:**
- Produces:
  - `Permission::ThemesAdvanced = 'themes.advanced'`, `Permission::reserved(): list<Permission>`; rola `admin` = wszystkie poza zastrzeżonymi; katalog ról z M2 ich nie pokazuje i nie pozwala nadać
  - komenda `app:user-permission {email} {permission} {--revoke}`, tylko dla `reserved()`, z wpisem audytu `user.permission_changed`
  - pola `overrides`, `custom_css`, `accept_contrast` w żądaniu

- [ ] **Step 1: Testy**
  - `no role has the reserved permission` i `a custom role cannot receive it`
  - `the command grants and revokes it`, `the command refuses an ordinary permission`
  - `an administrator without it cannot edit the account that has it` (reguła z M2)
  - `a client save keeps overrides and custom css`
  - `a client request with overrides or custom css is rejected`
  - `a client never receives custom css in props`
  - `poor contrast needs an explicit confirmation in the full mode` → bez `accept_contrast` błąd, z nim zapis
- [ ] **Step 2:** → FAIL.
- [ ] **Step 3:** Implementacja. Zmiana macierzy trafia na istniejące instalacje migracją danych jak w M2. Dostosuj test „administrator ma każde uprawnienie”: teraz każde poza zastrzeżonymi.
- [ ] **Step 4:** Testy → PASS; commit `feat(themes): add the advanced mode`.

### Task 6: Własny CSS na stronie

**Files:**
- Create: `app/Themes/CustomCssValidator.php`
- Modify: `SiteAppearanceData.php`, `resources/views/app.blade.php`, `resources/js/lib/page-resolver.ts`
- Test: `tests/Unit/Themes/CustomCssValidatorTest.php`, `AdvancedThemeTest.php`, `page-resolver.test.ts`

**Interfaces:**
- Produces: `CustomCssValidator::error(string $css): ?string`; element `<style id="theme-custom-css" nonce media>` po arkuszu motywu; `media="not all"` w panelu, `media="all"` na stronie.

Osobny element zamiast zagnieżdżania w selektorze, bo zagnieżdżone `@keyframes` nie działają, a niedomknięta klamra psułaby pozostałe style.

- [ ] **Step 1: Testy**
  - walidator odrzuca każdy zakazany fragment z „Global Constraints” (także `URL(` i `@IMPORT`) oraz 50 001 znaków; przepuszcza `@media (width >= 600px)`, `@keyframes`, `[data-slot='hero']`
  - `custom css is printed with the nonce on public pages`
  - `custom css is switched off in the panel`
  - `syncSurface` przełącza `media` w obu kierunkach
  - `restoring clears custom css and overrides`
- [ ] **Step 2:** → FAIL, implementacja, → PASS.
- [ ] **Step 3:** W edytorze: „Przywróć” z potwierdzeniem i krótka lista atrybutów `data-slot` pod polem.
- [ ] **Step 4:** `make test`, `make test-mysql`, `make check`, `make e2e`; przeglądarka z wymuszonym CSP, bez naruszeń w konsoli; przejście panel → strona → panel. Zrzuty do PR.
- [ ] **Step 5:** Zaktualizuj zdanie o własnym CSS w `docs/panel/README.md`; commit `feat(themes): apply custom css to the public site`; drugi PR.
