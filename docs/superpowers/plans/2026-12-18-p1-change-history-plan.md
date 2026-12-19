# P1: czytelna historia zmian — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Każdy formularz treści (strona, artykuł, usługa, FAQ, pozycja menu, sekcja strony głównej) pokazuje czytelną historię „kto, kiedy, co: stara → nowa wartość” oraz pełne porównanie i przywracanie wersji; audyt globalny filtruje po rekordzie i osobie i linkuje do rekordu.

**Architecture:** Bez migracji. Wersje nowych typów trafiają do istniejącej polimorficznej `content_revisions` przez rozszerzony `ContentSnapshots` i kontrakt `Snapshotable` na modelach. Audyt (`audit_logs`) dalej bez treści; brakujące zdarzenia usług i FAQ dochodzą jako nowe przypadki `AuditAction`. Front składa istniejące komponenty `RecordHistory` i `revision-changes`.

**Tech Stack:** Laravel 13, PHP 8.5, Pest, Inertia v3 + React, spatie/laravel-data (typy TS generowane), Wayfinder, Vitest (`test:ui`).

**Spec:** `docs/superpowers/specs/2026-12-18-ai-assistant-chat-and-change-history-design.md` (sekcje „P1”, „Pełne porównanie wersji w P1”).

## Global Constraints

- Żadnej migracji w P1; `content_revisions` i `audit_logs` bez zmian schematu.
- Audyt nie przechowuje treści: pola długie (`body`, `description`, `answer`, treść sekcji) zapisywane jako `RecordAuditEvent::redacted()`.
- Limit wersji na rekord: `ContentSnapshots::KEEP` (20), jak dziś.
- Przywrócenie wersji nie zmienia stanu publikacji (`published`/status zostaje bieżący).
- UI tylko z publicznego API design systemu (ADR-019); bez `className`, arbitrary values, `dark:`.
- Nowe etykiety w `lang/en`, `lang/pl`, `lang/de` (bramka `LocalizationCatalogGateTest` wymaga zgodnych kluczy).
- Po zmianie tras: `make artisan ARGS='wayfinder:generate --no-interaction'`; po zmianie Data: `make artisan ARGS='typescript:transform'` (sprawdź nazwę komendy w `composer.json`/`package.json`).
- PHP: `make composer ARGS='exec pint -- <pliki> --format agent'`. Testy: `make test ARGS='--filter=...'`, front `make npm ARGS='run test:ui -- <plik>'`.
- Gałąź `feat/change-history` od `develop` w osobnym worktree; commit dopiero na polecenie człowieka (AGENTS.md).
- Wskaźnik „człowiek/AI” NIE jest w P1 (brak źródła danych); dochodzi w P3 razem z `change_sets`.

## Review Focus

1. **Przywrócenie po późniejszej edycji:** przywrócenie zapisuje najpierw bieżący stan jako wersję, więc samo przywrócenie da się cofnąć — test w Task 3.
2. **Zapis bez zmian:** zapis usługi/FAQ bez zmian nie tworzy nowej wersji (deduplikacja) — test w Task 2.
3. **Usunięty rekord:** usunięcie usługi/FAQ/pozycji menu kasuje jej wersje (`forget`), a wpisy audytu usuniętego rekordu wyświetlają się bez linku i bez błędu — testy w Task 2 i Task 6.
4. **Treść redagowana:** wartość `body`/`answer` nigdy nie trafia do propsów historii ani audytu — test w Task 5.
5. **Brak uprawnień:** użytkownik bez `viewAny` audytu nie dostaje historii; przywrócenie bez `update` daje 403 i nic nie zmienia — testy w Task 3 i Task 4.

---

### Task 1: Audyt usług i FAQ (oraz akcja `CreateService`)

**Files:**
- Create: `app/Actions/Services/CreateService.php`
- Modify: `app/Enums/AuditAction.php`, `app/Actions/Services/UpdateService.php`, `app/Http/Controllers/Admin/Services/ServiceController.php` (store, destroy, destroyMany), `app/Actions/Faqs/CreateFaq.php`, `app/Actions/Faqs/UpdateFaq.php`, `app/Http/Controllers/Admin/Faqs/FaqController.php` (destroy), `lang/{en,pl,de}/admin.php` (`audit.actions.*`)
- Test: `tests/Feature/Admin/ServiceAuditTest.php`, `tests/Feature/Admin/FaqAuditTest.php`

**Interfaces:**
- Produces: `AuditAction::ServiceCreated = 'service.created'`, `ServiceUpdated = 'service.updated'`, `ServiceDeleted = 'service.deleted'`, `FaqCreated = 'faq.created'`, `FaqUpdated = 'faq.updated'`, `FaqDeleted = 'faq.deleted'`.
- Produces: `CreateService::handle(array $attributes, ?array $translations, User $actor): Service` (logika przeniesiona z `ServiceController::store`).
- Zmiana sygnatur: `UpdateService::handle(..., ?User $actor = null)` bez zmian; `CreateFaq::handle(array $attributes, ?User $actor = null)`, `UpdateFaq::handle(Faq $faq, array $attributes, string $expectedUpdatedAt, ?User $actor = null)`.

- [ ] **Step 1: Testy (czerwone)**
  - `service store writes service.created with name, slug, published values and redacted description` — `assertDatabaseHas('audit_logs', ['action' => 'service.created', 'subject_id' => $id])`, `changes.name.new === 'Warsztaty'`, `changes.description === ['redacted' => true]`.
  - `service update audits only changed fields` — zmiana samej nazwy → `array_keys(changes) === ['name']`, `old`/`new` poprawne; body zmienione → `changes.body.redacted`.
  - `service destroy and destroyMany audit service.deleted per record`.
  - `faq create/update/destroy audit faq.* with question values and redacted answer`.
  - `failed optimistic lock writes no audit entry` (konflikt `updated_at` → brak wpisu).
- [ ] **Step 2:** `make test ARGS='--filter="ServiceAuditTest|FaqAuditTest"'` → FAIL.
- [ ] **Step 3:** Implementacja: audyt w tej samej transakcji przez `RecordAuditEvent`; wartości jawne: `name`/`question`, `slug`, `published`, `seo_title`, `noindex`; redagowane: `description`, `body`, `answer`, `seo_description`. Zmiany per pole wyliczane z `getOriginal()` vs zapisane (wzór: `UpdateMenuItem::auditValue`). Etykiety akcji po en/pl/de.
- [ ] **Step 4:** Testy zielone + `--filter="ServiceControllerTest|FaqControllerTest|LocalizationCatalogGate"` bez regresji.
- [ ] **Step 5:** Pint; commit `feat(audit): audit service and faq changes` (po zgodzie).

### Task 2: Wersje treści dla usług, FAQ, pozycji menu i sekcji strony głównej

**Files:**
- Create: `app/Contracts/Content/Snapshotable.php`
- Modify: `app/Services/Content/ContentSnapshots.php`, `app/Models/{Service,Faq,MenuItem,HomeSection}.php`, `app/Actions/Services/UpdateService.php`, `app/Actions/Faqs/UpdateFaq.php`, `app/Actions/Navigation/UpdateMenuItem.php`, `app/Actions/Home/UpdateHomeSection.php`, miejsca usuwania tych rekordów (`ServiceController::destroy/destroyMany`, `FaqController::destroy`, `DeleteMenuItem`)
- Test: `tests/Feature/Content/RecordSnapshotsTest.php`

**Interfaces:**
- Produces: `interface Snapshotable { public function toContentSnapshot(): array; public function applyContentSnapshot(array $snapshot): void; }` (`applyContentSnapshot` używane w Task 3; nie dotyka pól publikacji, `position`, `parent_id` w menu ani `updated_at`).
- Produces: `ContentSnapshots::record(Page|Article|Snapshotable $record, ?int $authorId): void`, `query(...)`, `forget(...)`, `capture(...)` z tym samym typem unii. Dla `Snapshotable` `capture()` zwraca `$record->toContentSnapshot()`.
- Kształt snapshotu: pola treści modelu (fillable minus id, znaczniki czasu, pola publikacji, pozycja) + `translations` keyed po `locale` dla modeli z tłumaczeniami (`Service`); `HomeSection`: `content` jako tablica.

- [ ] **Step 1: Testy (czerwone)** (dataset po 4 typach):
  - `update records the previous content as a revision` — po zmianie tytułu/nazwy jest 1 wiersz `content_revisions` z poprzednią wartością w `snapshot`.
  - `saving without changes adds no revision`.
  - `keeps at most KEEP revisions`.
  - `deleting the record forgets its revisions`.
  - `conflict on updated_at stores no revision`.
- [ ] **Step 2:** `make test ARGS='--filter=RecordSnapshotsTest'` → FAIL.
- [ ] **Step 3:** Implementacja: modele implementują `Snapshotable`; każda akcja `Update*` woła `$this->snapshots->record($locked, $actor?->id)` w transakcji przed `fill()` (wzór `UpdatePage.php:64`); usunięcia wołają `forget`.
- [ ] **Step 4:** Zielone + `--filter="UpdatePage|UpdateArticle|ContentRevision"` bez regresji.
- [ ] **Step 5:** Pint; commit `feat(content): keep revisions for services, faqs, menu and home sections`.

### Task 3: Porównanie i przywracanie wersji nowych typów

**Files:**
- Create: `app/Support/Content/SnapshotSubjects.php`, `app/Actions/Content/RestoreRecordRevision.php`, `app/Http/Controllers/Admin/Content/RecordRevisionController.php`
- Modify: `app/Services/Content/RevisionDiff.php`, `routes/admin.php`, `app/Enums/AuditAction.php` (+ `lang/*/admin.php`)
- Test: `tests/Feature/Content/RecordRevisionTest.php`

**Interfaces:**
- Consumes: `Snapshotable`, `ContentSnapshots` (Task 2).
- Produces: `SnapshotSubjects::MAP = ['service' => Service::class, 'faq' => Faq::class, 'menu-item' => MenuItem::class, 'home-section' => HomeSection::class]`, `SnapshotSubjects::resolve(string $type, int $id): Snapshotable&Model` (404 dla nieznanego typu).
- Produces: `RevisionDiff::handleRecord(Snapshotable $record, ContentRevision $revision): RevisionDiffData` — płaskie porównanie kluczy snapshotu (tłumaczenia jako `locale` pola), ten sam `RevisionDiffFieldData` co strony.
- Produces: trasy `admin.records.revisions.show` (`GET /admin/records/{type}/{id}/revisions/{revision}`, JSON `RevisionDiffData`) i `admin.records.revisions.restore` (`POST .../restore`), obie `can:update` na rozwiązanym rekordzie.
- Produces: `AuditAction::RecordRevisionRestored = 'content.revision_restored'`; `RestoreRecordRevision::handle(Snapshotable&Model $record, ContentRevision $revision, User $actor): void`.

- [ ] **Step 1: Testy (czerwone):**
  - `shows the diff of a service revision` — JSON zawiera pole `name` z `old`/`new`.
  - `restore applies the snapshot, keeps published, records current state first and audits content.revision_restored` — po przywróceniu `published` niezmienione, liczba wersji +1, wpis audytu istnieje.
  - `restore twice returns to the state before the first restore` (Review Focus 1).
  - `revision of another record returns 404`; `unknown type returns 404`.
  - `user without update ability gets 403 and nothing changes` (Review Focus 5).
- [ ] **Step 2:** `make test ARGS='--filter=RecordRevisionTest'` → FAIL.
- [ ] **Step 3:** Implementacja wg interfejsów; przywrócenie w transakcji z `lockForUpdate`, `record()` bieżącego stanu, `applyContentSnapshot`, `updated_at` odświeżone, audyt. Wayfinder generate.
- [ ] **Step 4:** Zielone.
- [ ] **Step 5:** Pint; commit `feat(content): compare and restore revisions of services, faqs, menu and home sections`.

### Task 4: Historia i wersje na formularzach

**Files:**
- Modify: `app/Actions/Content/ShareContentRevisions.php` (typ `Page|Article|Snapshotable`, adresy podglądu/przywracania w propsie), `ServiceController::edit`, `FaqController::edit` (dodać `ShareRecordHistory` i `ShareContentRevisions`), `MenuItemController::edit`, `HomeSectionController::edit` (dodać `ShareContentRevisions`), `resources/js/components/admin/revision-changes.tsx` (przyjmuje adresy z propsu zamiast tras stron/artykułów), formularze usług, FAQ, menu i sekcji (`resources/js/pages/admin/{services,faqs,navigation,home-sections}/…`)
- Test: `tests/Feature/Content/ShareRevisionsTest.php`, `resources/js/components/admin/revision-changes.test.tsx`

**Interfaces:**
- Consumes: trasy z Task 3.
- Produces: prop `revisions: list<RevisionListItemData>` rozszerzony o `showUrl: string`, `restoreUrl: string` (dla stron i artykułów wskazują dotychczasowe trasy).

- [ ] **Step 1: Testy (czerwone):** edit usługi/FAQ udostępnia `recordHistory` i `revisions` z `showUrl` na `admin.records.revisions.show`; użytkownik bez `viewAny` audytu nie dostaje `recordHistory` (Review Focus 5); Vitest: komponent pobiera diff z `showUrl` i wysyła przywrócenie na `restoreUrl`.
- [ ] **Step 2:** `make test ARGS='--filter=ShareRevisionsTest'` i `make npm ARGS='run test:ui -- revision-changes'` → FAIL.
- [ ] **Step 3:** Implementacja; formularze składają `RecordHistory` i panel wersji tak jak `articles/edit.tsx`.
- [ ] **Step 4:** Zielone + `make npm ARGS='run test:ui -- record-history'`, `ui-contract`.
- [ ] **Step 5:** Commit `feat(admin): show history and revisions on service, faq, menu and home section forms`.

### Task 5: Czytelna oś czasu: „pole: stara → nowa”

**Files:**
- Create: `app/Data/Admin/Audit/AuditChangeData.php`
- Modify: `app/Data/Admin/Audit/AuditLogListItemData.php` (pole `changes: list<AuditChangeData>`, `changedFields` zostaje), `resources/js/components/admin/record-history.tsx`, `lang/{en,pl,de}/admin.php` (`history.change`, `history.changedOnly`)
- Test: `tests/Feature/Audit/AuditChangeDataTest.php`, `resources/js/pages/admin/record-history.test.tsx`

**Interfaces:**
- Produces: `AuditChangeData(string $field, ?string $old, ?string $new, bool $redacted)`; wartości skalarne rzutowane na string, bool jako `tak`/`nie` po stronie frontu, tablice jako `null` + `redacted = true`; teksty dłuższe niż 120 znaków ucięte na granicy słowa z „…”.

- [ ] **Step 1: Testy (czerwone):** redagowane pole ma `old = new = null`, `redacted = true` i wartość treści nie występuje w JSON propsów (Review Focus 4); długa wartość ucięta na granicy słowa; Vitest: wpis pokazuje „Nazwa: Stara → Nowa” oraz „Treść: zmieniono” dla redagowanego.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja.
- [ ] **Step 4:** Zielone + `AuditLogControllerTest` bez regresji.
- [ ] **Step 5:** Commit `feat(audit): show old and new values in record history`.

### Task 6: Audyt globalny: filtr po rekordzie, osobie i dacie, link do rekordu

**Files:**
- Create: `app/Support/Audit/AuditSubjectLinks.php`
- Modify: `app/Http/Requests/Admin/Audit/ListAuditLogsRequest.php`, `app/Data/Admin/Audit/AuditLogListItemData.php` (`subjectUrl: ?string`), `resources/js/pages/admin/audit/index.tsx`, `resources/js/components/admin/record-history.tsx` (link „Wszystkie zmiany tego rekordu” z filtrem), `lang/*/admin.php`
- Test: `tests/Feature/Audit/AuditLogFiltersTest.php`, `resources/js/pages/admin/audit/index.accessibility.test.tsx`

**Interfaces:**
- Produces: filtry listy `subject_type` (allowlista: `page, article, service, faq, menu-item, home-section` → klasy jak w `SnapshotSubjects` + `Page`, `Article`), `subject_id` (int), `actor` (id użytkownika), `from`/`to` (daty `Y-m-d`, włącznie, po `created_at`).
- Produces: `AuditSubjectLinks::url(string $subjectType, ?int $subjectId): ?string` — trasa edycji, gdy rekord istnieje; `null` dla usuniętego lub nieznanego typu.

- [ ] **Step 1: Testy (czerwone):** filtr po `subject_type=service&subject_id=X` zwraca tylko wpisy tej usługi; filtr `actor`; filtr `from`/`to` obejmuje cały dzień końcowy; niedozwolony `subject_type` → błąd walidacji 422/redirect z błędem; wpis usuniętej usługi ma `subjectUrl = null` i strona się renderuje (Review Focus 3).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja (wzór: istniejący filtr `action` w `ListQuery`).
- [ ] **Step 4:** Zielone + `make npm ARGS='run test:ui -- audit'`.
- [ ] **Step 5:** Commit `feat(audit): filter the audit log by record and person`.

### Weryfikacja końcowa (po Task 6)

- `make test` (pełny), `make check`, `make e2e` jeśli dotyczy ekranów audytu/formularzy.
- Ręcznie w przeglądarce (worktree, jasny i ciemny motyw): edycja usługi → historia „stara → nowa”, porównanie wersji, przywrócenie i jego cofnięcie; audyt globalny z filtrem po rekordzie.
