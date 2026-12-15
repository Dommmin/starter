# FORMA PR 8 — przełącznik linku logowania

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: decyzja D6 właściciela z 2026-12-15 w [22 — dema branżowe](../../foundation/22-industry-demos.md), obejmująca jedną migrację opisaną niżej. Kod powstał na podstawie odczytu repozytorium i nie był uruchamiany.

Numer 8 oznacza kolejność powstania planu. PR wchodzi **przed PR 5**, który ukrywa link na stronie FORMY.

## Problem

Nagłówek publicznej strony zawsze pokazuje gościom „Zaloguj się” (`public-header.tsx`, pasek i menu mobilne). Na stronie firmy bez kont klientów ten link jest zbędny, a administrator nie może go ukryć.

## Wynik końcowy

- W ustawieniach strony, w sekcji „Wygląd”, jest przełącznik „Link logowania w nagłówku”. Domyślnie włączony, więc istniejące strony się nie zmieniają.
- Po wyłączeniu link znika z paska i z menu mobilnego. Adres `/login` działa dalej.
- Przycisk rejestracji zależy nadal tylko od tego, czy rejestracja jest włączona.
- Zalogowany użytkownik widzi swoje menu konta bez zmian.

## Czego NIE robić

- Nie zmieniaj tras logowania, Fortify, polityk ani ról. To ustawienie wyglądu, nie kontrola dostępu.
- Nie twórz zmiennej w `.env` ani klucza w `config/`.
- Nie zmieniaj klucza cache `site_settings:v9`. Dochodzi pole, a odczyt ma wartość domyślną dla starego zapisu.
- Nie dodawaj innych migracji i nie edytuj istniejących.
- Nie ukrywaj linku logowania w komentarzach pod artykułem.

## Zakazy wspólne

- Nie uruchamiaj `migrate:fresh`, `db:seed`, `demo:reset`, `make fresh` ani `make seed` na lokalnej bazie. Testy Pest używają SQLite, a `make e2e` własnej bazy `_e2e`.
- Nie edytuj `.env`. Nie twórz migracji. Nie dodawaj ani nie aktualizuj zależności.
- Nie edytuj (także tymczasowo) plików spoza tabeli „Pliki”. Nieśledzony `database/seeders/ArticleShowcaseSeeder.php` i nieśledzone pliki w `docs/` są cudze: nie dodawaj ich do indeksu.
- Git: bez `git add .`, `git add -A`, `git commit -a`, `stash`, `reset`, `rebase`, `--no-verify`, `LEFTHOOK=0`. Bez pushu i bez PR.
- TypeScript: bez `any`, `@ts-ignore`, `@ts-expect-error` i bez wyłączania reguł linta.
- Nie usuwaj i nie osłabiaj testów, nie podnoś budżetów (`bundle-budget.json`, `perf.spec.ts`), nie dodawaj `retries`, `waitForTimeout` ani `test.skip`.
- `resources/js/types/generated.d.ts` zmienia wyłącznie `make composer ARGS='types:generate'`.
- Komendy tylko przez `make`. Nie używaj hostowego PHP/Node ani gołego `docker compose run app`.

Wyjątek od zakazu migracji: ten PR dodaje dokładnie jedną, z kroku 2. Nie uruchamiaj `migrate` na lokalnej bazie; testy Pest migrują własną bazę SQLite.

## Zależności

Brak.

```bash
git fetch origin
```

```bash
git switch -c feat/login-link-setting origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś.

```bash
grep -rn "default_content_format" app/Models/SiteSetting.php app/Actions/Settings/UpdateSiteSettings.php app/Http/Requests/Admin/Settings/UpdateSiteSettingsRequest.php
```

Oczekiwane: wyniki w każdym z 3 plików.

```bash
grep -n "'article_display' => \$settings->articleDisplay()" app/Repositories/Settings/SiteSettingsRepository.php
```

```bash
grep -n "announcement: \$this->announcement(\$locale)," app/Repositories/Settings/SiteSettingsRepository.php
```

```bash
grep -n "const guestActionsInMenu = !auth.user && navItems.length > 0;" resources/js/design-system/primitives/public-header.tsx
```

```bash
grep -n "'contact_auto_reply'" resources/js/pages/admin/site-settings/site-settings-form.tsx
```

Oczekiwane: 4 wyniki.

## Pliki

| Plik | Zmiana |
| --- | --- |
| `database/migrations/<data>_add_show_login_link_to_site_settings_table.php` | nowa kolumna |
| `app/Models/SiteSetting.php` | PHPDoc i cast |
| `app/Data/Settings/SiteSettingsInputData.php` | pole wejściowe |
| `app/Data/Settings/SiteSettingsData.php` | pole publiczne |
| `app/Data/Admin/Settings/SiteSettingsFormData.php` | pole formularza |
| `app/Http/Requests/Admin/Settings/UpdateSiteSettingsRequest.php` | walidacja |
| `app/Actions/Settings/UpdateSiteSettings.php` | zapis i audyt |
| `app/Repositories/Settings/SiteSettingsRepository.php` | odczyt |
| `lang/{pl,en,de}/admin.php`, `lang/{pl,en,de}/validation.php` | teksty |
| `resources/js/types/generated.d.ts` | generowany |
| `resources/js/design-system/primitives/public-header.tsx` | ukrycie linku |
| `resources/js/pages/admin/site-settings/site-settings-form.tsx` | przełącznik |
| `tests/Feature/Admin/SiteSettingsTest.php` | nowe testy |
| `resources/js/design-system/primitives/public-header.accessibility.test.tsx` | nowy test |
| `resources/js/design-system/primitives/public-chrome.accessibility.test.tsx` | pole w `makeSite()` |
| `resources/js/pages/admin/site-settings/site-settings-form.accessibility.test.tsx` | pole w danych i asercja |

---

## Krok 1 — testy (najpierw)

### PHP

Na końcu `tests/Feature/Admin/SiteSettingsTest.php`:

```php
test('the sign-in link of the public header can be hidden and is kept when the form omits it', function () {
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.showLoginLink', true));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['show_login_link' => false]))
        ->assertSessionHasNoErrors();

    $settings = SiteSetting::query()->sole();
    expect($settings->show_login_link)->toBeFalse()
        ->and(AuditLog::query()->sole()->changes['show_login_link'])->toEqual(['old' => true, 'new' => false]);

    $this->get(route('admin.site-settings.edit'))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('settings.showLoginLink', false));

    $this->put(route('admin.site-settings.update'), siteSettingsPayload([
        'updated_at' => $settings->updated_at->toIso8601String(),
    ]))->assertSessionHasNoErrors();

    expect($settings->fresh()->show_login_link)->toBeFalse();

    auth()->logout();
    $this->get('/')->assertInertia(fn (Assert $inertia) => $inertia->where('site.showLoginLink', false));
    // Only the link is hidden; signing in still works.
    $this->get(route('login'))->assertOk();
});

test('an invalid sign-in link switch is rejected and nothing is saved', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.site-settings.update'), siteSettingsPayload(['show_login_link' => 'maybe']))
        ->assertSessionHasErrors('show_login_link');

    expect(SiteSetting::query()->exists())->toBeFalse();
});
```

Nazwy trasy edycji i klucza `settings` sprawdź w teście „the edit form shows the fallback name…” w tym samym pliku. Jeśli są inne, użyj tamtych i zapisz to w raporcie.

```bash
make test ARGS='--filter=SiteSettingsTest'
```

Oczekiwane: pierwszy nowy test czerwony, bo brakuje właściwości `site.showLoginLink`. Drugi czerwony, bo nieznane pole nie daje błędu walidacji. Pozostałe zielone.

### React

W `public-header.accessibility.test.tsx`:

1. Do `currentPage` dodaj `showLoginLink: true,`, a w `afterEach` `currentPage.showLoginLink = true;`.
2. W mocku `usePage`, obok `auth`, dodaj `site: { showLoginLink: currentPage.showLoginLink },`.
3. Po teście „offers the register action only while sign-up is enabled” dodaj:

```tsx
    it('hides the sign-in link when the site turns it off', async () => {
        const item = { id: 'work', label: 'Work', href: '/work' };
        const hasLogin = () =>
            Array.from(document.querySelectorAll('a')).some(
                (link) => link.getAttribute('href') === '/login',
            );

        await render(<PublicHeader navItems={[item]} />);
        expect(hasLogin()).toBe(true);

        await act(async () => {
            mountedRoots.splice(0).forEach((root) => root.unmount());
        });
        document.body.replaceChildren();

        currentPage.showLoginLink = false;
        currentPage.registerUrl = null;
        const container = await render(<PublicHeader navItems={[item]} />);
        expect(hasLogin()).toBe(false);

        // The menu panel has no sign-in link either.
        await act(async () => {
            container
                .querySelector<HTMLButtonElement>(
                    'button[aria-label="a11y.openMenu"]',
                )
                ?.click();
        });
        await settleLazyPopup(() => import('./mobile-nav-panel'));
        expect(document.querySelector('[role="dialog"]')).not.toBeNull();
        expect(hasLogin()).toBe(false);
    });
```

Kształt pozycji menu porównaj z innymi testami w tym pliku i w razie różnicy użyj tamtego.

```bash
make npm ARGS='exec -- vp test --dom resources/js/design-system/primitives/public-header.accessibility.test.tsx'
```

Oczekiwane: nowy test czerwony na drugim `hasLogin()` (`true` zamiast `false`).

## Krok 2 — migracja i model

```bash
make artisan ARGS='make:migration add_show_login_link_to_site_settings_table --table=site_settings --no-interaction'
```

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->boolean('show_login_link')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropColumn('show_login_link');
        });
    }
};
```

Migracja tylko dodaje kolumnę z wartością domyślną. Poprzednia wersja kodu działa na nowym schemacie.

`SiteSetting.php`: w PHPDoc po `$default_content_format` dodaj `@property bool $show_login_link Sign-in link for guests in the public header.`, a w `casts()` po `'default_content_format'` `'show_login_link' => 'boolean',`.

## Krok 3 — zapis

1. `SiteSettingsInputData`: ostatni parametr konstruktora `public ?bool $showLoginLink = null,`. W PHPDoc: `@param  bool|null  $showLoginLink  Sign-in link in the public header, or null to keep the setting.`
2. `UpdateSiteSettingsRequest`: reguła po `default_content_format`: `'show_login_link' => ['sometimes', 'required', 'boolean'],`. W budowaniu danych, po `defaultContentFormat: …`:

```php
            showLoginLink: isset($validated['show_login_link']) ? (bool) $validated['show_login_link'] : null,
```

3. `UpdateSiteSettings`: w `AUDITED_FIELDS` po `'default_content_format',` dodaj `'show_login_link',`, a w `handle()` po linii z `defaultContentFormat`:

```php
                ...($input->showLoginLink === null ? [] : ['show_login_link' => $input->showLoginLink]),
```

## Krok 4 — odczyt

`SiteSettingsRepository`:

- w typie `Snapshot`, po `article_display?`, dodaj `show_login_link?: bool,`;
- w `load()` po `'article_display' => …` dodaj `'show_login_link' => $settings->show_login_link,`;
- `missing()` zostaje bez zmian;
- w `current()` po `announcement: …` dodaj:

```php
            // Settings never saved, or a snapshot cached before this field.
            showLoginLink: $snapshot['show_login_link'] ?? true,
```

`SiteSettingsData`: ostatni parametr `public bool $showLoginLink = true,`. Do opisu klasy dopisz zdanie: „`showLoginLink` is false when the administrator hid the sign-in link of the public header.”

`SiteSettingsFormData`: po `public ContentFormat $defaultContentFormat,` dodaj `public bool $showLoginLink,`. W `blank()` po `defaultContentFormat: …` dodaj `showLoginLink: true,`, a w metodzie budującej dane z modelu `showLoginLink: $settings->show_login_link,`.

```bash
make composer ARGS='types:generate'
```

Oczekiwany diff w `generated.d.ts`: `showLoginLink: boolean` w `SiteSettingsData` i `SiteSettingsFormData`. Inne zmiany → STOP.

## Krok 5 — teksty

`lang/*/admin.php`, po `'defaultThemeHelp'`:

| Plik | `showLoginLink` | `showLoginLinkHelp` |
| --- | --- | --- |
| pl | `Link logowania w nagłówku` | `Widoczny dla gości strony. Po wyłączeniu zalogujesz się nadal pod adresem /login.` |
| en | `Sign-in link in the header` | `Shown to visitors of the site. When it is off, you can still sign in at /login.` |
| de | `Anmeldelink in der Kopfzeile` | `Für Besucher der Website sichtbar. Auch ohne den Link ist die Anmeldung unter /login möglich.` |

`lang/*/validation.php`, w tablicy `attributes`, przed `'site_name'`: `'show_login_link' =>` `'link logowania'` (pl), `'sign-in link'` (en), `'Anmeldelink'` (de).

## Krok 6 — nagłówek

W `public-header.tsx`:

1. Po `const { registerUrl } = auth;`:

```tsx
    // Optional: error pages may render without the shared settings.
    const site = page.props.site as
        | App.Data.Settings.SiteSettingsData
        | undefined;
    const showLoginLink = site?.showLoginLink ?? true;
    const hasAuthControls =
        Boolean(auth.user) || showLoginLink || registerUrl !== null;
```

2. `guestActionsInMenu`:

```tsx
    const guestActionsInMenu =
        !auth.user && hasAuthControls && navItems.length > 0;
```

3. W `authControls` otocz przycisk z `LogIn` warunkiem `{showLoginLink && ( … )}`.
4. W `footer` menu mobilnego otocz przycisk `variant="outline"` z `loginUrl` tym samym warunkiem.
5. Blok `<div className={guestActionsInMenu ? … }>{authControls}</div>` renderuj tylko przy `{hasAuthControls && ( … )}`, żeby pusty element nie zostawiał odstępu.

## Krok 7 — formularz w panelu

W `site-settings-form.tsx` dodaj `show_login_link` w tych samych 7 miejscach co `contact_auto_reply`:

| Miejsce | Wpis |
| --- | --- |
| `SiteSettingsFormState` | `show_login_link: boolean;` |
| `TabValues` | `show_login_link: boolean;` |
| stan początkowy | `show_login_link: settings.showLoginLink,` |
| `inlineKeys` | `'show_login_link',` |
| `handleChange` | osobny `if` jak dla `contact_auto_reply` |
| wysyłane dane | `show_login_link: data.show_login_link,` |
| `values` zakładki | `show_login_link: form.data.show_login_link,` |

W sekcji `appearance`, po polu `default_theme`:

```tsx
                    {
                        type: 'switch',
                        name: 'show_login_link',
                        label: t('admin.siteSettings.fields.showLoginLink'),
                        hint: t('admin.siteSettings.fields.showLoginLinkHelp'),
                    },
```

Testy:

- `site-settings-form.accessibility.test.tsx`: w danych po `contactAutoReply: false,` dodaj `showLoginLink: true,`, a w teście „edits the announcement bar…” w `toMatchObject` `show_login_link: true,`.
- `public-chrome.accessibility.test.tsx`: w obiekcie z `makeSite()` dodaj `showLoginLink: true,`.

## Krok 8 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check:fix'
```

```bash
make test ARGS='--filter=SiteSettingsTest'
```

```bash
make test ARGS='--filter=ValidationAttributeNamesTest'
```

```bash
make npm ARGS='run test:ui'
```

```bash
make check
```

```bash
make npm ARGS='run build'
```

Commit:

```
feat(settings): let administrators hide the header sign-in link
```

## Kryteria akceptacji

- [ ] Bez zmiany ustawienia nagłówek wygląda jak dotąd.
- [ ] Po wyłączeniu linku nie ma go w pasku ani w menu mobilnym, a `/login` odpowiada 200.
- [ ] Zmiana jest w dzienniku audytu.
- [ ] Zapis bez pola `show_login_link` zachowuje poprzednią wartość.
- [ ] `generated.d.ts` zmieniło wyłącznie `types:generate`.

## Ograniczenia tego planu

- Ukrycie linku nie jest zabezpieczeniem. Dostęp do panelu chronią logowanie i uprawnienia.
- Na publicznym demo panel nie zapisuje zmian, więc ustawienie pochodzi z seedera zestawu (PR 5).

## Warunki zatrzymania

- krok 0 nie znajduje którejś nazwy;
- `types:generate` zmienia niezwiązane typy;
- test wymaga zmiany trasy, polityki albo klucza cache;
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
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr8-login-link-plan.md w repozytorium starter. Wchodzi przed PR 5.
Najważniejsze:
1. Gałąź feat/login-link-setting od origin/develop.
2. Dokładnie jedna nowa migracja; nie uruchamiaj migrate na lokalnej bazie.
3. To ustawienie wyglądu: nie ruszaj Fortify, tras, polityk ani ról.
4. Nie zmieniaj klucza cache site_settings:v9; odczyt ma ?? true.
5. Nowy klucz walidacji wymaga nazwy w lang/*/validation.php (ValidationAttributeNamesTest).
6. generated.d.ts tylko przez make composer ARGS='types:generate'.
7. Link znika w dwóch miejscach: w pasku i w menu mobilnym.
8. Po Vitest nie oceniaj wyglądu bez make npm ARGS='run build'.
Jeden commit: feat(settings): let administrators hide the header sign-in link
Bez pushu i PR. Na końcu raport w formacie z planu.
```
