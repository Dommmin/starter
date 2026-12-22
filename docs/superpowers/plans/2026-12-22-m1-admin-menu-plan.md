# M1: Menu panelu — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** jedna definicja menu panelu, z której wynikają boczne menu z podmenu, wyszukiwarka i widoczność zgodna z dostępem do tras.

**Architecture:** drzewo menu jest zdefiniowane w PHP (`App\Support\AdminMenu`). Wymagane uprawnienie nie jest wpisywane drugi raz: pochodzi z middleware `can:` i `module:` trasy, do której prowadzi pozycja. Serwer wysyła panelowi już przefiltrowane drzewo, a React tylko je rysuje i przeszukuje.

**Tech Stack:** Laravel 13, Inertia v3 + React, spatie/laravel-permission, spatie/laravel-data, Pest, Vitest.

**Spec:** ustalenia poniżej (rozmowa z właścicielem 2026-12-22). Następne plany: [M2 role](2026-12-22-m2-roles-plan.md), [M3 motywy](2026-12-22-m3-custom-themes-plan.md).

## Ustalenia

- Bez prawa podglądu pozycja znika, a wejście z adresu daje 403.
- Z samym podglądem ekran jest tylko do odczytu.
- Akcja, do której brak uprawnień, nie jest pokazywana. `disabled` z wyjaśnieniem służy tylko blokadom, które użytkownik sam usunie (np. nic nie zaznaczono).
- Nowa pozycja menu to jeden wpis w jednym pliku i trasa z `->can()`.

## Wymagana zgoda właściciela

Zadanie 5 usuwa regułę „w środowisku `local` każdy ma wszystkie uprawnienia” (`User::hasPermission`). Lokalne konto bez roli straci dostęp do panelu; naprawia to `make artisan ARGS='app:user-role email admin'`. Pozostałe zadania od tej zgody nie zależą.

## Global Constraints

- Gałąź `feat/admin-menu` od aktualnego `origin/develop`, w osobnym worktree. Lokalny `develop` jest za nim o PR #305 i #306.
- Komendy tylko przez `make`; testy Pest na SQLite.
- Bez nowych zależności, migracji, tokenów i wariantów design systemu.
- Teksty w `lang/{en,pl,de}/admin.php`. TS strict, bez `className` poza prymitywami.
- Najwyżej trzy poziomy: grupa → pozycja → podpozycja.
- Cele dotykowe mają co najmniej 44 px; układ działa od 320 px.
- Dotychczasowe `id`, kolejność i etykiety pozycji zostają.

## Review Focus

1. Trasa zapisana w cache (`route:cache`): menu nadal odczytuje uprawnienia. Test w zadaniu 1.
2. Grupa, w której użytkownik nie widzi żadnej pozycji, znika razem z nagłówkiem. Test w zadaniu 1.
3. Rodzic niedostępny, dziecko dostępne: dziecko zajmuje miejsce rodzica i nie ginie. Test w zadaniu 1.
4. Zapytanie z `ł`, wielkimi literami lub kilkoma słowami znajduje pozycję. Test w zadaniu 3.
5. Adres podpozycji podświetla tylko ją (`aria-current` raz), a rodzic jest rozwinięty. Test w zadaniu 2.

## Pliki

| Plik | Rola |
|---|---|
| `app/Support/AdminMenu/AdminMenu.php` | definicja drzewa (jedyne miejsce edycji) |
| `app/Support/AdminMenu/MenuNode.php` | jedna pozycja: id, etykieta, trasa, ikona, dzieci |
| `app/Support/AdminMenu/RouteAccess.php` | czy użytkownik wejdzie na trasę |
| `app/Support/AdminMenu/BuildAdminMenu.php` | przefiltrowane drzewo dla użytkownika |
| `app/Data/Admin/Menu/AdminMenuGroupData.php`, `AdminMenuItemData.php` | kontrakt dla Reacta |
| `resources/js/lib/admin-menu-icons.ts` | nazwa ikony → komponent lucide |
| `resources/js/lib/fold-text.ts` | porównywanie bez znaków diakrytycznych |

---

### Task 1: Drzewo menu i dostęp po stronie serwera

**Files:**
- Create: pliki PHP z tabeli wyżej
- Modify: `app/Http/Middleware/HandleInertiaRequests.php`
- Test: `tests/Feature/Admin/AdminMenuTest.php`

**Interfaces:**
- Produces:
  - `MenuNode::make(string $id, string $label, string $route, string $icon): self`, `->children(MenuNode ...$nodes): self`, `->sections(array $sections): self` (kotwice `#section-x`: id => klucz etykiety, tylko w wyszukiwarce), `->keywords(string $translationKey): self`
  - `AdminMenu::groups(): list<array{id: string, label: string|null, defaultOpen: bool, nodes: list<MenuNode>}>`, `AdminMenu::footer(): list<MenuNode>`
  - `RouteAccess::allows(User $user, string $routeName): bool`
  - `BuildAdminMenu::handle(User $user): array{groups: list<AdminMenuGroupData>, footer: list<AdminMenuItemData>}`
  - `AdminMenuItemData(string $id, string $label, string $href, string $icon, list<string> $keywords, bool $searchOnly, list<AdminMenuItemData> $children)`
  - prop Inertii `adminMenu` (closure), tylko dla obszaru `admin` i zalogowanego użytkownika

- [ ] **Step 1: Napisz testy**

```php
/** @return list<AdminMenuItemData> wszystkie pozycje i dzieci, bez searchOnly */
function menuEntries(User $user): array { /* spłaszcz wynik BuildAdminMenu */ }

test('every visible entry opens for the role', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    foreach (menuEntries($user) as $entry) {
        expect($this->actingAs($user)->get($entry->href)->status())->toBe(200, $entry->id);
    }
})->with(UserRole::cases());

test('every hidden entry is forbidden for the role', function (UserRole $role) {
    $visible = array_column(menuEntries(User::factory()->withRole($role)->create()), 'id');
    // dla każdego węzła AdminMenu spoza $visible: get(route(...)) === 403
})->with([UserRole::Editor, UserRole::Viewer]);

test('every menu route declares its permission', function () {
    // każda trasa z AdminMenu poza admin.index i admin.design-system ma middleware "can:"
});

test('a disabled module hides its entries', function () {
    config(['modules.faq' => false]);
    expect(array_column(menuEntries(User::factory()->admin()->create()), 'id'))->not->toContain('faqs');
});

test('a group without visible entries is left out', function () {
    // viewer: brak grupy 'system' i 'communication'
});

test('a child stays reachable when its parent is hidden', function () {
    // RouteAccess podmieniony atrapą: rodzic false, dziecko true → dziecko na poziomie pozycji
});

test('access is read from cached routes', function () {
    // skompiluj kolekcję (Route::getRoutes()->compile() + CompiledRouteCollection), wynik bez zmian
});

test('the menu is shared with panel pages only', function () {
    // admin.index: has('adminMenu.groups'); home: missing('adminMenu')
});
```

`UserFactory::withRole(UserRole $role)` istnieje jako metoda prywatna; zmień ją na publiczną.

- [ ] **Step 2:** `make test ARGS='--filter=AdminMenuTest'` → FAIL (brak klas).
- [ ] **Step 3: Zaimplementuj `RouteAccess`.** Pobierz trasę po nazwie (brak trasy → `false`), przejdź po `gatherMiddleware()`:
  - `can:{ability}` → `Gate::forUser($user)->allows($ability)`; `can:{ability},{Klasa}` → z klasą modelu;
  - `can:` z parametrem trasy, który nie jest klasą → `LogicException` (menu prowadzi tylko do ekranów bez rekordu);
  - `module:{nazwa}` → `Module::from($nazwa)->isEnabled()`;
  - reszta middleware jest pomijana.
- [ ] **Step 4: Przepisz drzewo z `admin-layout.tsx` do `AdminMenu`** z tą samą kolejnością grup i pozycji. Zmiany względem dziś:
  - `newsletter` dostaje dziecko `newsletter-settings` → `admin.newsletter.settings.edit`;
  - `redirects` dostaje dziecko `not-found` → `admin.redirects.not-found.index`;
  - `site-settings` dostaje `sections()` z dziesięcioma dotychczasowymi kotwicami;
  - `design-system` → trasa `admin.design-system` (istnieje tylko lokalnie);
  - w grupie `website` zostaje znacznik `// app:make-resource: new navigation items`.
- [ ] **Step 5:** Zaimplementuj `BuildAdminMenu` (etykiety tłumaczone na serwerze, `href` względny) i prop `adminMenu`.
- [ ] **Step 6:** `make test ARGS='--filter=AdminMenuTest'` → PASS. Pozycja, której widoczność się zmieniła (np. `redirects`, `contact-forms`), ma teraz dostęp trasy; wypisz takie różnice w PR.
- [ ] **Step 7:** `make composer ARGS='types:generate'`, Pint, commit `feat(admin): define the panel menu on the server`.

### Task 2: Boczne menu jako drzewo

**Files:**
- Create: `resources/js/lib/admin-menu-icons.ts`
- Modify: `resources/js/layouts/admin-layout.tsx`, `resources/js/design-system/primitives/admin-shell.tsx`, `resources/js/types/global.d.ts`, `package.json` (zakres `test:ui`)
- Test: `resources/js/design-system/primitives/admin-shell.accessibility.test.tsx`, `resources/js/layouts/admin-layout.test.tsx`

**Interfaces:**
- Consumes: prop `adminMenu` z Task 1.
- Produces: `AdminNavItem.children?: AdminNavChild[]`, gdzie `AdminNavChild` zyskuje `isCurrent: boolean` i `searchOnly?: boolean`; `adminMenuIcon(name: string): LucideIcon` (nieznana nazwa → `Boxes`).

- [ ] **Step 1: Testy powłoki**
  - `draws children below their parent when the parent is expanded`
  - `expands the parent of the current page and marks only the child as current` → jeden element z `aria-current="page"`
  - `toggles children with a separate button` → przycisk ma `aria-expanded`, `aria-controls` i nazwę zawierającą etykietę rodzica; kliknięcie rodzica nadal nawiguje
  - `does not draw searchOnly children`
  - test axe rozwiniętego drzewa: brak naruszeń
- [ ] **Step 2: Testy layoutu**
  - `renders the menu it receives` (dwie grupy, footer)
- [ ] **Step 3:** W `AdminMenuTest` dodaj `every icon of the menu is mapped`: test czyta klucze z `resources/js/lib/admin-menu-icons.ts` i porównuje z ikonami `AdminMenu`; brak pokrycia daje FAIL, a nie cichą ikonę zastępczą. Skrypt `test:ui` w `package.json` nie obejmuje `resources/js/layouts`, więc dopisz ten katalog. Uruchom `make npm ARGS='run test:ui'` → FAIL.
- [ ] **Step 4: Implementacja.** Stan rozwinięcia pozycji trzymaj tym samym mechanizmem co stan grup (localStorage), z kluczem `item:{id}`. Bieżąca jest najbardziej szczegółowa pasująca pozycja. Z `admin-layout.tsx` usuń tablicę menu, `when`, `enabled` i zbędne importy tras.
- [ ] **Step 5:** Rolę w nagłówku bierz z `t('admin.users.role.' + role)`, także dla `viewer` (dziś brak etykiety).
- [ ] **Step 6:** Testy → PASS; `make npm ARGS='run types:check'` bez błędów.
- [ ] **Step 7:** Usuń z `auth.can` klucze, których po zmianie nikt nie czyta (`grep` w `resources/js`), razem z typami i asercjami. Zostają co najmniej `accessAdminPanel`, `manageSiteSettings`, `useAssistantChat`, `manageApiTokens`. Asercje `auth.can.*` usuniętych kluczy zamień na obecność pozycji w `adminMenu`, nie kasuj testów.
- [ ] **Step 8:** Commit `feat(admin): draw the panel menu as a tree`.

### Task 3: Wyszukiwarka

**Files:**
- Create: `resources/js/lib/fold-text.ts`, `resources/js/lib/fold-text.test.ts`
- Modify: `command-palette.tsx`, `admin-shell.tsx`, `multi-select-field.tsx`, `resources/js/lib/slug.ts`
- Test: `command-palette.search.test.tsx`

**Interfaces:**
- Produces: `foldText(value: string): string` — małe litery, bez znaków diakrytycznych, z transliteracją `ł đ ð ø æ œ ß þ` przeniesioną ze `slug.ts`. `slugify` i `multi-select-field` używają jej zamiast własnych kopii.

- [ ] **Step 1: Testy**

```ts
expect(foldText('Użytkownicy')).toBe('uzytkownicy');
expect(foldText('Strona GŁÓWNA')).toBe('strona glowna');
```

W palecie:
  - `finds entries without diacritics` („uzytk” → „Użytkownicy”)
  - `matches words in any order` („ustaw motyw” → „Motyw” w „Ustawienia strony”)
  - `puts label matches before keyword matches`
  - `shows the parent of a sub-entry` → w wierszu widać etykietę rodzica
  - `shows the navigation heading once`
  - `shows children of the matched parent`
- [ ] **Step 2:** `make npm ARGS='run test:ui'` → FAIL.
- [ ] **Step 3: Implementacja.** Każde słowo zapytania musi wystąpić w etykiecie, rodzicu lub słowach kluczowych. Kolejność: etykieta zaczyna się od zapytania, etykieta zawiera, reszta; w obrębie poziomu kolejność menu. Podpozycja ma grupę „Nawigacja”, a rodzica w `description`. Widoczne dzieci (nie `searchOnly`) są też na liście przed wpisaniem zapytania.
- [ ] **Step 4:** Testy → PASS, także `slug.test` i testy `multi-select-field`.
- [ ] **Step 5:** Commit `feat(admin): search the panel menu without diacritics`.

### Task 4: Akcje zgodne z uprawnieniami i generator

**Files:**
- Modify: `ServiceController.php`, `ProjectController.php` i ich `*AbilitiesData`, `resources/js/pages/admin/{services,projects}/index.tsx`, `app/Support/ResourceGenerator/ResourceGenerator.php`, `.ai/rules/frontend.md`
- Test: `ViewerRoleTest.php`, `MakeAdminResourceCommandTest.php`, test strony listy usług

**Interfaces:**
- Produces: `ServiceAbilitiesData` i `ProjectAbilitiesData` z polem `bool $update`; generator dopisuje do `AdminMenu.php` wpis `MenuNode::make('{kebab}', 'admin.{camel}.navLabel', 'admin.{kebab}.index', 'boxes'),`.

- [ ] **Step 1: Testy**
  - do datasetu `ViewerRoleTest` dodaj `admin.services.index`, `admin.projects.index` oraz pozostałe trasy widoczne w menu podglądu
  - `a viewer gets no edit links for services and projects` → `can.update` = `false`
  - test React: przy `can.update: false` nazwa jest zwykłym tekstem i nie ma akcji „Edytuj”
  - generator: wpis trafia do `AdminMenu.php` przed znacznik, plik layoutu bez zmian, brak znacznika nadal daje konflikt
- [ ] **Step 2:** Uruchom testy → FAIL.
- [ ] **Step 3:** Implementacja. `update` na liście pochodzi z `hasPermission(Permission::ServicesUpdate)` / `ProjectsUpdate`, jak dziś `delete`.
- [ ] **Step 4:** Sprawdź pozostałe listy z menu tą samą miarą: link prowadzi do trasy, której wymaganie użytkownik spełnia. Znalezione przypadki napraw tak samo i wypisz w PR.
- [ ] **Step 5:** W `.ai/rules/frontend.md` dopisz zasadę z „Ustaleń” (ukryte / tylko odczyt / `disabled`) w trzech punktach.
- [ ] **Step 6:** Testy → PASS; commit `fix(admin): hide actions the role cannot use`.

### Task 5: Prawdziwe uprawnienia lokalnie (po zgodzie)

**Files:** Modify: `app/Models/User.php`, komentarz w `HorizonServiceProvider.php`; Test: `PermissionMatrixTest.php`

- [ ] **Step 1: Test**

```php
test('the local environment follows the role too', function () {
    app()->detectEnvironment(fn () => 'local');
    expect(User::factory()->viewer()->create()->hasPermission(Permission::PagesUpdate))->toBeFalse();
});
```

- [ ] **Step 2:** FAIL → usuń warunek `environment('local')` z `hasPermission` → PASS.
- [ ] **Step 3:** Sprawdź, że lokalne logowanie jednym kliknięciem nadal wybiera administratora, a seedery dają role.
- [ ] **Step 4:** Commit `fix(auth): apply panel permissions in local`.

### Task 6: Sprawdzenie całości

- [ ] `make test`, `make check`, `make e2e`.
- [ ] Przeglądarka jako administrator, redaktor i podgląd: 320, 768 i 1280 px, jasny i ciemny, sama klawiatura, wyszukiwanie „uzytk” i „motyw”. Zrzuty do PR.
- [ ] Opis PR: różnice widoczności z Task 1, naprawione przypadki z Task 4, wpływ Task 5 na konta lokalne.
