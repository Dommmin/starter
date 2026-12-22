# M2: Role w panelu — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** administrator tworzy w panelu własne role i dla każdej sekcji wybiera: brak, podgląd, edycja albo pełny dostęp.

**Architecture:** role i uprawnienia zostają w tabelach spatie/laravel-permission. Katalog sekcji grupuje istniejące uprawnienia w poziomy, a menu z M1 reaguje samo, bo czyta wymagania tras. Reguła „nie dasz więcej, niż masz” działa na serwerze przy rolach i przy kontach.

**Tech Stack:** Laravel 13, spatie/laravel-permission, Inertia v3 + React, Pest, Vitest.

**Spec:** ustalenia poniżej (rozmowa z właścicielem 2026-12-22). Wymaga scalonego [M1](2026-12-22-m1-admin-menu-plan.md).

## Ustalenia

- Role tworzy się w panelu. Może to robić także klient, ale tylko z uprawnień, które sam ma (wariant polecany, przyjęty do planu).
- Role `admin`, `editor`, `viewer` są wbudowane: można je obejrzeć i skopiować, nie można ich zmienić ani usunąć.
- Konto ma najwyżej jedną rolę, jak dziś.

## Wymagana zgoda właściciela

1. Nowe uprawnienie `roles.manage`, przyznane roli `admin`.
2. Migracja samych danych, która uruchamia `RolePermissionSeeder` (dodaje uprawnienie, nie zmienia schematu, nie rusza własnych ról).
3. Zaostrzenie zarządzania kontami: nie można edytować ani usunąć konta, które ma więcej uprawnień niż edytujący.

## Global Constraints

- Gałąź `feat/panel-roles` od `origin/develop` po scaleniu M1.
- Bez zmian schematu i nowych zależności.
- Zapis i usunięcie roli wymagają `password.confirm`, jak przy kontach.
- Każda zmiana roli trafia do dziennika audytu.
- Nazwa roli: 2–50 znaków, unikalna bez względu na wielkość liter; `admin`, `editor`, `viewer`, `none` i ich tłumaczenia są zarezerwowane.
- Teksty w `lang/{en,pl,de}/admin.php`; układ działa od 320 px.

## Review Focus

1. Ktoś z prawem do kont, ale bez pełnych uprawnień, próbuje nadać `admin` lub przejąć konto administratora przez zmianę e-maila: 403 lub błąd, bez zmiany danych. Testy w zadaniu 3.
2. Ręcznie wysłane uprawnienie spoza własnych: błąd walidacji, rola bez zmian. Test w zadaniu 2.
3. Usunięcie roli, którą ktoś ma: blokada z liczbą kont, konta nie tracą dostępu po cichu. Test w zadaniu 2.
4. Zapis edycji bez podglądu tej samej sekcji: podgląd dodaje się sam. Test w zadaniu 1.
5. Wdrożenie nowej wersji (`RolePermissionSeeder`) nie zmienia własnych ról. Test w zadaniu 1.

---

### Task 1: Katalog sekcji i poziomów

**Files:**
- Create: `app/Support/Permissions/PermissionCatalog.php`, `app/Data/Admin/Roles/PermissionSectionData.php`, migracja `sync_role_management_permission` (wygenerowana przez artisan)
- Modify: `app/Enums/Permission.php` (`case RolesManage = 'roles.manage'`)
- Test: `tests/Feature/Permissions/PermissionCatalogTest.php`, `PermissionMatrixTest.php`

**Interfaces:**
- Produces:
  - `PermissionCatalog::sections(): list<PermissionSectionData>`
  - `PermissionSectionData(string $id, string $label, list<string> $view, list<string> $edit, list<string> $full)`; każdy poziom zawiera poprzedni
  - `PermissionCatalog::normalize(list<string> $names): list<string>` — dodaje `panel.access` oraz `view_any` i `view` sekcji, w której coś wybrano; wynik posortowany i bez powtórzeń

- [ ] **Step 1: Testy**

```php
test('every permission belongs to exactly one section', function () {
    // suma full wszystkich sekcji + panel.access == Permission::cases() + GeneratedPermissions::names()
});
test('a section is graded from view to full', function () {
    $pages = /* sekcja pages */;
    expect($pages->view)->toEqualCanonicalizing(['pages.view_any', 'pages.view', 'pages.preview'])
        ->and($pages->edit)->toContain('pages.publish')->not->toContain('pages.delete')
        ->and($pages->full)->toContain('pages.force_delete');
});
test('editing a section includes seeing it', function () {
    expect((new PermissionCatalog)->normalize(['tags.update']))
        ->toBe(['panel.access', 'tags.update', 'tags.view', 'tags.view_any']);
});
test('the seeder leaves custom roles alone', function () { /* rola „Sklep” z tags.view_any po dwóch seedach bez zmian */ });
test('generated resources get their own section', function () { /* config permissions.resources = widgets */ });
```

- [ ] **Step 2:** `make test ARGS='--filter=PermissionCatalogTest'` → FAIL.
- [ ] **Step 3: Implementacja.** Sekcja to część nazwy przed kropką. Poziomy według zdolności:
  - podgląd: `view_any`, `view`, `preview`;
  - pełny (ponad edycję): `delete`, `force_delete`, `restore`, `view_trashed`, `import`, `export`, `send`, `manage`;
  - edycja: wszystkie pozostałe.

  `horizon.view` trafia do sekcji `system` jako pełny. Etykieta sekcji to istniejący `navLabel` pozycji menu, a gdy go brak, `admin.roles.sections.{id}`.
  Każdy poziom daje `view_any` razem z `view` i zawsze `panel.access`: ekrany i linki zakładają, że kto widzi listę, otworzy rekord.
- [ ] **Step 4:** Testy → PASS, commit `feat(roles): group permissions into sections`.

### Task 2: Tworzenie, edycja i usuwanie ról

**Files:**
- Create: `app/Actions/Roles/{SaveRole,DeleteRole}.php`, `app/Support/Permissions/GrantGuard.php`, `app/Policies/RolePolicy.php`, `app/Http/Controllers/Admin/Roles/RoleController.php`, `app/Http/Requests/Admin/Roles/SaveRoleRequest.php`, `app/Data/Admin/Roles/{RoleRowData,RoleEditorData}.php`
- Modify: `routes/admin.php`, `app/Enums/AuditAction.php`, `AppServiceProvider` (rejestracja policy modelu `Role`), `AdminMenu.php`
- Test: `tests/Feature/Admin/RoleManagementTest.php`

**Interfaces:**
- Consumes: `PermissionCatalog::normalize()`.
- Produces:
  - `GrantGuard::covers(User $actor, iterable $permissions): bool` — czy aktor ma każde z uprawnień
  - `SaveRole::handle(User $actor, ?Role $role, string $name, list<string> $permissions): Role`
  - `DeleteRole::handle(User $actor, Role $role): void`
  - trasy `admin.roles.{index,create,store,edit,update,destroy}`; `index` z `->can('viewAny', Role::class)`
  - akcje audytu `role.created`, `role.updated`, `role.deleted`

- [ ] **Step 1: Testy**
  - `an administrator creates a role and its holder sees only those entries` → rola z `tags.*` podglądem; menu z M1 ma pozycję `tags`, nie ma `pages`; `admin.pages.index` daje 403
  - `an actor cannot grant a permission they lack` → błąd `permissions`, brak nowej roli
  - `built-in roles cannot be changed or deleted` → 403, macierz bez zmian
  - `nobody edits the role they hold` → 403
  - `a role in use cannot be deleted` → błąd `role` z liczbą kont, rola istnieje
  - `reserved and duplicate names are rejected` dla `Admin`, `none`, `Administrator`, `sklep` przy istniejącym `Sklep`
  - `a stale form is rejected` → błąd `conflict`, jak przy kontach
  - `role changes are audited`
  - `editors and viewers get 403` dla wszystkich sześciu tras
- [ ] **Step 2:** `make test ARGS='--filter=RoleManagementTest'` → FAIL.
- [ ] **Step 3: Implementacja.** Policy: `roles.manage` dla każdej operacji; `update` i `delete` dodatkowo wymagają, że rola nie jest wbudowana, nie jest rolą aktora i `GrantGuard::covers` jej obecnych uprawnień. Zapis i audyt w jednej transakcji z blokadą wiersza; po niej `PermissionRegistrar::forgetCachedPermissions()`.
- [ ] **Step 4:** W `AdminMenu` dodaj `roles` jako dziecko `users` (`admin.roles.index`).
- [ ] **Step 5:** Zaktualizuj `.ai/rules/security-auth.md` i ADR-009: dziś zabraniają edytora ról w panelu.
- [ ] **Step 6:** Testy, także `AdminMenuTest` → PASS; commit `feat(roles): manage panel roles`.

### Task 3: Własne role na kontach

**Files:**
- Modify: `app/Models/User.php`, `AssignUserRole.php`, `CreateUser.php`, `UpdateUser.php`, `DeleteUser.php`, `UserPolicy.php`, `StoreUserRequest.php`, `UpdateUserRequest.php`, `ListAdminUsersRequest.php`, `UserIndexController.php`, `UserController.php`, `UserFormData.php`, `UserRoleCommand.php`, `CreateUserCommand.php`, `PrepareE2eCommand.php`, `InitProjectCommand.php`
- Test: `AdminUserManagementTest.php`, `UserRoleCommandTest.php`, `CreateUserActionTest.php`

**Interfaces:**
- Produces:
  - `User::panelRoleName(): ?string` — nazwa dowolnej roli; `panelRole(): ?UserRole` zostaje tylko dla wbudowanych
  - `AssignUserRole::handle(User $user, ?string $role, ?User $actor): void`; `CreateUser` i `UpdateUser` też przyjmują `?string $role`
  - atrybut `role` użytkownika: `string|null`; nowy `roleLabel` (wbudowane przetłumaczone, własne z nazwą)
  - `UserEditorData.roles: list<{value: string, label: string}>` — tylko role, które aktor może nadać

- [ ] **Step 1: Testy**
  - `a custom role is assigned from the user form`
  - `an actor cannot assign a role broader than their own` → błąd `role`, konto bez zmian
  - `an actor cannot edit or delete an account with more permissions` → 403, e-mail bez zmian
  - `the form offers only roles the actor may assign`
  - `the user list filters by a custom role and shows its name`
  - `the last administrator cannot be moved to a custom role`
  - komenda: `app:user-role email Sklep` nadaje własną rolę; nieznana nazwa kończy się kodem `INVALID`
- [ ] **Step 2:** Uruchom te trzy pliki → FAIL.
- [ ] **Step 3: Implementacja.** `UserPolicy::update` i `delete` dodają `GrantGuard::covers($user, uprawnienia konta)`, licząc role i uprawnienia nadane bezpośrednio. Walidacja roli: istnieje w tabeli `roles` i mieści się w `GrantGuard`. `GuardLastAdministrator` bez zmian.
  Lista kont: `can.update` i `can.delete` przenieś z poziomu strony do wiersza, bo odpowiedź `UserPolicy` zależy od konta, którego dotyczy.
- [ ] **Step 4:** `grep -rn "panelRole\|UserRole" app` i sprawdź każde pozostałe użycie: ma dotyczyć wyłącznie ról wbudowanych.
- [ ] **Step 5:** Testy → PASS; commit `feat(users): assign custom roles`.

### Task 4: Ekrany

**Files:**
- Create: `resources/js/pages/admin/roles/{index,create,edit,role-form,permission-matrix}.tsx`, `resources/js/lib/permission-level.ts` z testem
- Modify: `users/user-form.tsx`, `users/index.tsx`, `types/auth.ts`, `admin-layout.tsx` (etykieta z `roleLabel`), `lang/{en,pl,de}/admin.php`
- Test: `resources/js/pages/admin/roles/role-form.accessibility.test.tsx`

**Interfaces:**
- Produces: `permissionLevel(section, selected): 'none' | 'view' | 'edit' | 'full' | 'custom'`, `applyLevel(section, selected, level): string[]`

Układ (na wąskim ekranie sekcja to karta z wyborem pod nazwą):

```
Nazwa roli  [ Sklep                ]
Zacznij od  [ kopia: Redaktor    v ]

Sekcja            Dostęp
Strony            [ Podgląd      v ]   Szczegóły v
Artykuły          [ Pełny        v ]   Szczegóły v
Użytkownicy       [ Brak         v ]   Szczegóły v
```

- [ ] **Step 1: Testy** `permissionLevel` / `applyLevel` (każdy poziom, zestaw niepełny → `custom`, zmiana jednej sekcji nie rusza innych) oraz formularza:
  - `shows built-in roles read-only with a copy action`
  - `disables levels the actor cannot grant and says why`
  - `opens single permissions under details`
  - test axe bez naruszeń
- [ ] **Step 2:** → FAIL.
- [ ] **Step 3: Implementacja** z istniejących prymitywów (`ResourceTable`, `ResourceForm`, `SelectField`, `CheckboxGroupField`, `Collapsible`). Uprawnienia w „Szczegółach” mają etykiety `admin.roles.abilities.{zdolność}` w trzech językach; test pilnuje kompletu. Listy ról zaszyte w `user-form.tsx` i `users/index.tsx` zastąp danymi z serwera.
- [ ] **Step 4:** Testy i `make npm ARGS='run types:check'` → PASS; commit `feat(roles): add role screens`.

### Task 5: Ekrany przy dowolnym zestawie uprawnień

Dotąd istniały trzy zestawy uprawnień, więc część ekranów nie zna przypadku „podgląd bez edycji”.

**Files:** Test: `tests/Feature/Admin/CustomRoleAccessTest.php`; Modify: ekrany, które test wskaże

Znane z przeglądu M1 (przypadki niemożliwe przy trzech wbudowanych rolach):

- „Usuń” w monitorze 404 (`redirects.not-found.destroy`) wymaga tylko `redirects.view_any`. Zanim powstanie poziom „podgląd”, trasa potrzebuje własnego wymagania — za zgodą właściciela.
- Kosz wpuszcza tylko z `pages.view_trashed` i pokazuje także artykuły: bramka ma przepuszczać przy prawie do któregokolwiek typu, a lista filtrować po typie.
- Wyniki wyszukiwarki panelu i ekran jakości prowadzą do tras edycji bez sprawdzania uprawnień.
- Ustawienia strony, ustawienia AI i status systemu pokazują „Zapisz”/„Usuń” przy samym podglądzie.


- [ ] **Step 1: Test** z datasetem wszystkich sekcji katalogu:
  - rola z samym podglądem sekcji: każda widoczna pozycja menu daje 200, a trasy zapisu tej sekcji 403
  - rola z edycją: ekran edycji 200, usuwanie 403
- [ ] **Step 2: Test React** dla ustawień strony: konto z `site_settings.view` bez `update` widzi pola tylko do odczytu i nie widzi „Zapisz”. Dziś ekran nie dostaje tej informacji; dodaj `canUpdate` do `SiteSettingsEditorData`.
- [ ] **Step 3:** Ten sam przegląd dla newslettera, przekierowań, formularzy kontaktowych, statusu systemu, asystenta i dashboardu. Napraw znalezione przypadki, listę podaj w PR.
- [ ] **Step 4:** Commit `fix(admin): respect view-only access on every screen`.

### Task 6: Sprawdzenie całości

- [ ] `make test`, `make test-mysql`, `make check`, `make e2e` z nową podróżą w `users.spec.ts`: utwórz rolę, nadaj ją, zaloguj się i sprawdź menu.
- [ ] Przeglądarka: 320 i 1280 px, oba tryby kolorów, klawiatura. Zrzuty do PR.
- [ ] Opis PR: zgody, migracja danych, zaostrzona edycja kont. Zmiana dotyczy uprawnień, więc wymaga review człowieka.
