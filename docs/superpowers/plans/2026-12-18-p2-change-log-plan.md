# P2: dziennik zmian i cofanie — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Każda zmiana treści wykonana przez program (w P3: przez czat AI) trafia do dziennika zmian z pełnym stanem „przed” i „po”; człowiek cofa pojedynczy krok albo cały zestaw, nowsze ręczne zmiany nigdy nie są nadpisywane po cichu, a samo cofnięcie da się cofnąć.

**Architecture:** Dwie nowe tabele (`change_sets`, `change_entries`) i serwis `ChangeRecorder`, który opakowuje wywołanie istniejącej akcji (`CreatePage`, `UpdateService`…) i zapisuje snapshot przed/po w tej samej transakcji. Snapshoty i ich przywracanie korzystają z mechanizmów P1 (`ContentSnapshots::capture`, `Snapshotable`, logika `RestoreContentRevision`/`RestoreRecordRevision` wydzielona do `ApplySnapshot`). Cofnięcie zapisuje się jako nowy zestaw (`source = undo`), więc cofnięcie cofnięcia działa tym samym mechanizmem. Bez UI: P3 (czat) dostaje gotowe akcje i trasy JSON/redirect.

**Tech Stack:** Laravel 13, PHP 8.5, Pest, MySQL/SQLite (testy na SQLite; migracja zgodna z MySQL i PostgreSQL).

**Spec:** `docs/superpowers/specs/2026-12-18-ai-assistant-chat-and-change-history-design.md` (sekcje „Podział na projekty” pkt 2, „Reguły cofania (P2)”, „Rozstrzygnięcia po przeglądzie wykonawcy”, „Decyzje człowieka” pkt 1 i 3).

## Global Constraints

- Zgoda człowieka na migracje `change_sets` i `change_entries`: udzielona 2026-12-18 (spec, „Decyzje człowieka” pkt 1). Migracje wyłącznie addytywne (tworzą tabele), z działającym `down()`.
- Retencja snapshotów dziennika: **90 dni**, potem `before`/`after` = `null`, zostają metadane (spec pkt 3).
- Limit: najwyżej **50** wpisów w jednym zestawie (model Shopify); 51. zapis rzuca wyjątek domenowy i nic nie zapisuje.
- Typy rekordów w dzienniku: `Page`, `Article`, `Service`, `Faq`, `MenuItem`, `HomeSection` (te same co w P1). Operacje: `create`, `update`.
- Cofnięcie `update`: tylko gdy bieżący stan pól zmienionych przez krok równa się „po”; inaczej konflikt z listą pól; „cofnij mimo to” wymaga jawnej flagi `force` per wpis. Porównanie pomija `updated_at`, `position` i autorów.
- Cofnięcie `create`: `Page`/`Article` → kosz (istniejące `DeletePage`/`DeleteArticle`), `Service`/`Faq` → `published = false`, `HomeSection` → `enabled = false`, `MenuItem` → `DeleteMenuItem` (patrz Ruling w Review Focus). Nic nie jest kasowane trwale poza pozycją menu utworzoną przez ten sam zestaw.
- Cofnięcie zestawu: wpisy w odwrotnej kolejności; konflikt jednego wpisu nie przerywa reszty — wynik wylicza pominięte.
- Każde cofnięcie: nowy zestaw `source = undo` z `reverts_change_set_id`, wpis w `audit_logs` (bez treści — `RecordAuditEvent`), autoryzacja `update` na każdym rekordzie w chwili cofania.
- Widzi i cofa zestaw tylko jego autor (`user_id`) — bez nowych uprawnień/ról (zmiana ról wymaga osobnej zgody).
- Dziennik NIE rejestruje zmian ręcznych z formularzy (spec: tylko wywołania programowe; ręczne zmiany pokazuje historia z P1).
- Bez UI w P2. Trasy zwracają JSON (podgląd) lub redirect z błędami walidacji (akcje), żeby P3 je wyrenderował.
- Komendy: `make artisan ARGS='make:migration ... --no-interaction'`, `make artisan ARGS='make:model ... -f --no-interaction'`, testy `make test ARGS='--filter=...'`, na koniec `make test-mysql` i `make test-pgsql` dla migracji, `make check`.
- Gałąź `feat/change-log` od `feat/change-history` (P2 korzysta z kodu P1) w worktree; commity lokalne, bez push.

## Review Focus

1. **Konflikt po ręcznej edycji:** krok AI zmienił tytuł, potem człowiek zmienił tytuł w formularzu → cofnięcie zwraca konflikt i niczego nie zmienia; z `force` przywraca „przed” — testy w Task 4.
2. **Zależność w zestawie:** zestaw tworzy stronę i pozycję menu na nią; cofnięcie zestawu usuwa pozycję menu przed przeniesieniem strony do kosza; gdy pozycja menu jest w konflikcie (pominięta), strona też jest pomijana (nie zostawiamy menu wskazującego na kosz) — test w Task 4.
3. **Cofnięcie cofnięcia:** cofnięcie zestawu, potem cofnięcie zestawu `undo` → stan jak po pierwotnym zestawie — test w Task 4.
4. **Wpis po retencji:** wpis z `pruned_at` nie da się cofnąć (czytelny błąd, nic się nie zmienia) — test w Task 6.
5. **Cudzy zestaw / brak uprawnień:** inny użytkownik dostaje 403; autor, który stracił `update` do rekordu, dostaje błąd dla tego wpisu i zero zmian w nim — testy w Task 5.

Ruling (do sprawdzenia przez człowieka): `MenuItem` nie ma kolumny ukrycia, a migracja jej dodania nie jest zatwierdzona — cofnięcie `create` pozycji menu ją usuwa (`DeleteMenuItem`). To pozycja stworzona przez program, więc nie ginie praca człowieka; gdy człowiek dodał pod nią podpozycje, wpis jest w konflikcie. P3 rozstrzygnie „pozycja menu tworzona jako ukryta” (wymaga osobnej decyzji o kolumnie).

Poza P2 (świadomie): publikacja/odrzucenie zestawu i kopie robocze opublikowanych rekordów (model Shopify) — trafiają do planu P3, bo zależą od narzędzi czatu; P2 daje im fundament (`change_sets.status` jest dodawany już teraz, żeby P3 nie potrzebował kolejnej migracji).

---

### Task 1: Tabele i modele dziennika

**Files:**
- Create: `database/migrations/2026_12_18_200000_create_change_sets_table.php`, `database/migrations/2026_12_18_200001_create_change_entries_table.php`, `app/Models/ChangeSet.php`, `app/Models/ChangeEntry.php`, `app/Enums/ChangeOperation.php`, `app/Enums/ChangeSetSource.php`, `app/Enums/ChangeSetStatus.php`, `database/factories/ChangeSetFactory.php`, `database/factories/ChangeEntryFactory.php`
- Test: `tests/Feature/ChangeLog/ChangeLogSchemaTest.php`

**Interfaces:**
- Produces: tabela `change_sets`: `id`, `user_id` (FK users, `nullOnDelete`), `conversation_id` (`string(36)`, nullable, index — w P3 wskaże `agent_conversations.id`, bez FK teraz), `source` (`string(16)`: `assistant`, `undo`), `status` (`string(16)`: `open`, `published`, `discarded`; domyślnie `open`), `summary` (`string(255)`, nullable), `reverts_change_set_id` (FK `change_sets`, nullable, `nullOnDelete`), `undone_at` (nullable), `undone_by` (FK users, nullable, `nullOnDelete`), `timestamps`; index (`user_id`, `created_at`).
- Produces: tabela `change_entries`: `id`, `change_set_id` (FK, `cascadeOnDelete`), `position` (`unsignedSmallInteger`), `subject_type` (`string`), `subject_id` (`unsignedBigInteger`), index (`subject_type`, `subject_id`), `operation` (`string(16)`), `before` (`json`, nullable), `after` (`json`, nullable), `undone_at` (nullable), `pruned_at` (nullable), `timestamps`; unique (`change_set_id`, `position`).
- Produces: `enum ChangeOperation: string { case Create = 'create'; case Update = 'update'; }`, `enum ChangeSetSource: string { case Assistant = 'assistant'; case Undo = 'undo'; }`, `enum ChangeSetStatus: string { case Open = 'open'; case Published = 'published'; case Discarded = 'discarded'; }`.
- Produces: `ChangeSet` (casts enumów i dat; `entries(): HasMany` po `position`; `user(): BelongsTo`; `reverts(): BelongsTo`), `ChangeEntry` (`before`/`after` jako `array`; `subject(): MorphTo`; `changeSet(): BelongsTo`).

- [ ] **Step 1: Test (czerwony):** `change log tables store a set with ordered entries` — fabryki tworzą zestaw z 2 wpisami; `$set->entries->pluck('position')` = `[0, 1]`; `$entry->subject` zwraca model; `before`/`after` wracają jako tablice. `deleting a set deletes its entries`. `migration rolls back cleanly` (`$this->artisan('migrate:rollback', ['--step' => 2])` bez błędu, potem `migrate`).
- [ ] **Step 2:** `make test ARGS='--filter=ChangeLogSchemaTest'` → FAIL (brak tabel).
- [ ] **Step 3:** Migracje (komentarz nagłówka jak w `2026_12_16_120000_create_sms_settings_table.php`: „Expand-only… owner approval 2026-12-18”), modele z atrybutem `#[Fillable]` jak sąsiednie modele, fabryki.
- [ ] **Step 4:** Zielone; `make test-mysql ARGS='--filter=ChangeLogSchemaTest'` i `make test-pgsql ARGS='--filter=ChangeLogSchemaTest'` zielone.
- [ ] **Step 5:** Pint; commit `feat(change-log): add change set and entry tables`.

### Task 2: Wspólne przywracanie snapshotu (`ApplySnapshot`)

**Files:**
- Create: `app/Actions/Content/ApplySnapshot.php`
- Modify: `app/Actions/Content/RestoreContentRevision.php`, `app/Actions/Content/RestoreRecordRevision.php` (korzystają z `ApplySnapshot` zamiast własnej logiki zapisu)
- Test: `tests/Feature/ChangeLog/ApplySnapshotTest.php`

**Interfaces:**
- Consumes: `ContentSnapshots::capture(Page|Article|(Snapshotable&Model))`, `Snapshotable::applyContentSnapshot`, istniejące odmowy w `RestoreRecordRevision` (`refuseUnrestorable`), `RedirectRenamedSlugs` (P1 fix).
- Produces: `ApplySnapshot::handle(Page|Article|(Snapshotable&Model) $record, array $snapshot, User $actor): void` — w bieżącej transakcji (wołający ją otwiera), na zablokowanym rekordzie: odmowy (`ValidationException`, nic nie zmienione), zastosowanie snapshotu (dla stron również sekcje i `layout_mode`, dla usług przekierowania sluga), `updated_by`/`updated_at`. **Bez** zapisu wersji i audytu — to robią wołający.
- Produces: `ApplySnapshot::changedFields(array $before, array $after): list<string>` — spłaszczone klucze (`translations.pl.title`, `sections`, `name`…) różniące się między dwoma snapshotami, bez `updated_at`, `position`, `created_by`, `updated_by`.

- [ ] **Step 1: Testy (czerwone):** dataset 6 typów: `applies a captured snapshot back onto the record` (zmień rekord, `handle($record, $before, $actor)`, `capture($record->fresh())` równa się `$before` na polach treści); `changedFields lists only differing content keys` (zmiana tytułu PL → `['translations.pl.title']`); `refuses a snapshot pointing at a missing target and changes nothing` (menu item → usunięta strona).
- [ ] **Step 2:** `make test ARGS='--filter=ApplySnapshotTest'` → FAIL.
- [ ] **Step 3:** Wydziel logikę; `RestoreContentRevision`/`RestoreRecordRevision` wołają `ApplySnapshot` i nadal same zapisują wersję i audyt.
- [ ] **Step 4:** Zielone + `--filter="ContentRevision|RecordRevision|RecordSnapshots"` bez regresji.
- [ ] **Step 5:** Pint; commit `refactor(content): share snapshot restore between revision paths`.

### Task 3: `ChangeRecorder` — zapis kroków

**Files:**
- Create: `app/Services/ChangeLog/ChangeRecorder.php`, `app/Exceptions/ChangeSetFull.php`
- Test: `tests/Feature/ChangeLog/ChangeRecorderTest.php`

**Interfaces:**
- Consumes: modele z Task 1, `ContentSnapshots::capture`.
- Produces: `ChangeRecorder::open(User $actor, ChangeSetSource $source, ?string $summary = null, ?string $conversationId = null, ?ChangeSet $reverts = null): ChangeSet`.
- Produces: `ChangeRecorder::create(ChangeSet $set, callable $create): Model` — `$create()` zwraca nowy rekord (jeden z 6 typów); wpis `operation=create`, `before=null`, `after=capture(rekord)`.
- Produces: `ChangeRecorder::update(ChangeSet $set, Model $record, callable $update): Model` — `before=capture` przed, `$update()` zwraca rekord, `after=capture` po; gdy `before == after` wpis nie powstaje.
- Wszystko w jednej transakcji z mutacją: wyjątek w `$create`/`$update` → brak wpisu i brak zmian. Pozycja = kolejny numer w zestawie. Przy 50 wpisach rzuca `ChangeSetFull` przed wywołaniem mutacji. Nieobsługiwany typ modelu → `InvalidArgumentException`.

- [ ] **Step 1: Testy (czerwone):** `records a created page with its after snapshot` (przez `CreatePage`); `records an update of a service with before and after` (przez `UpdateService`); `skips an update that changed nothing`; `an exception inside the step leaves no entry and no change` (akcja rzuca konflikt `updated_at`); `refuses the 51st entry without running the step`; `positions follow the call order`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja.
- [ ] **Step 4:** Zielone.
- [ ] **Step 5:** Pint; commit `feat(change-log): record content changes with before and after`.

### Task 4: Cofanie wpisu i zestawu

**Files:**
- Create: `app/Actions/ChangeLog/UndoChangeEntry.php`, `app/Actions/ChangeLog/UndoChangeSet.php`, `app/Data/ChangeLog/UndoOutcomeData.php`
- Modify: `app/Enums/AuditAction.php` (+ `lang/{en,pl,de}/admin.php` etykiety)
- Test: `tests/Feature/ChangeLog/UndoChangeTest.php`

**Interfaces:**
- Consumes: `ChangeRecorder` (Task 3), `ApplySnapshot` (Task 2), `DeletePage`, `DeleteArticle`, `DeleteMenuItem`, `ContentSnapshots::record` (przed cofnięciem `update` zapisz wersję jak przy przywracaniu z P1).
- Produces: `UndoOutcomeData(list<int> $undone, list<array{entryId: int, fields: list<string>}> $conflicts, list<array{entryId: int, reason: string}> $refused, ?int $undoSetId)`.
- Produces: `UndoChangeEntry::handle(ChangeEntry $entry, User $actor, ?ChangeSet $undoSet = null, bool $force = false): UndoOutcomeData` — reguły z Global Constraints; konflikt = `ApplySnapshot::changedFields(after, capture(bieżący))` ∩ pola zmienione przez krok (`changedFields(before, after)`) niepuste; dla `create` konfliktem jest zmiana dowolnego pola treści po kroku albo istnienie podpozycji menu dodanych później; wpis już cofnięty → `refused` „already undone”; rekord nie istnieje → `refused`; brak `update` (policy) → `refused`. Udane cofnięcie: `undone_at` na wpisie i zapis w `$undoSet` przez `ChangeRecorder` (dla `create`→ wpis `update` z „po” = stan ukryty/kosz, dla `update` → wpis `update` z „po” = before).
- Produces: `UndoChangeSet::handle(ChangeSet $set, User $actor, list<int> $forceEntryIds = []): UndoOutcomeData` — otwiera zestaw `source=undo`, `reverts=$set`, cofa wpisy od końca; strona/artykuł utworzone w zestawie nie trafiają do kosza, gdy pozycja menu z tego zestawu wskazująca na nie została pominięta; ustawia `undone_at`/`undone_by` na `$set`, gdy nic nie zostało pominięte; audyt `AuditAction::ChangeSetUndone = 'change_set.undone'` (zmiany: liczby `undone`/`skipped`, bez treści).

- [ ] **Step 1: Testy (czerwone):** `undoing a created page moves it to the trash`; `undoing created service, faq and home section hides them` (dataset); `undoing a created menu item deletes it`; `undoing an update restores before`; Review Focus 1 (konflikt bez zmian, potem `force` przywraca); Review Focus 2 (zależność strona–menu, w tym wariant z konfliktem menu); Review Focus 3 (cofnięcie zestawu `undo` przywraca stan po oryginale); `undoing twice reports already undone`; `set undo writes one audit entry without content`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja.
- [ ] **Step 4:** Zielone + regresja `--filter="ChangeLog|Content|Navigation"`.
- [ ] **Step 5:** Pint; commit `feat(change-log): undo change entries and sets safely`.

### Task 5: Trasy i polityka

**Files:**
- Create: `app/Policies/ChangeSetPolicy.php`, `app/Http/Controllers/Admin/ChangeLog/ChangeSetController.php`, `app/Http/Requests/Admin/ChangeLog/UndoChangeSetRequest.php`, `app/Data/ChangeLog/ChangeSetData.php`, `app/Data/ChangeLog/ChangeEntryData.php`
- Modify: `routes/admin.php`, `lang/{en,pl,de}/validation.php` (nazwy atrybutów, jeśli wymaga `ValidationAttributeNamesTest`)
- Test: `tests/Feature/ChangeLog/ChangeSetRoutesTest.php`

**Interfaces:**
- Consumes: `UndoChangeSet`, `UndoChangeEntry` (Task 4).
- Produces: `ChangeSetPolicy::view(User, ChangeSet)` i `undo(User, ChangeSet)` = `$user->id === $set->user_id`.
- Produces: `GET admin/change-sets/{changeSet}` → `admin.change-sets.show` (JSON `ChangeSetData`: id, source, status, summary, createdAt, undoneAt, entries: `ChangeEntryData` — id, position, subjectType (klucz jak w `SnapshotSubjects` + `page`/`article`), subjectId, operation, title (z `after` lub `before`), changedFields (`ApplySnapshot::changedFields`), undoneAt, pruned (bool), editUrl (`AuditSubjectLinks::urls`); **bez** pełnych snapshotów).
- Produces: `POST admin/change-sets/{changeSet}/undo` → `admin.change-sets.undo` (body: `force: list<int>` id wpisów, opcjonalne) → redirect back z flash `UndoOutcomeData` (lub błędy walidacji przy konflikcie: klucz `conflicts`).
- Produces: `POST admin/change-entries/{changeEntry}/undo` → `admin.change-entries.undo` (body: `force: bool`).

- [ ] **Step 1: Testy (czerwone):** autor widzi JSON bez pól `before`/`after`; inny użytkownik → 403 na wszystkich trasach i brak zmian (Review Focus 5); autor bez `update` do rekordu → wpis w `refused`, rekord bez zmian; `force` z obcym id wpisu → 422; `undo` zestawu z konfliktem → sesja ma `conflicts` z listą pól.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja; `make artisan ARGS='wayfinder:generate --no-interaction'`; `typescript:transform`.
- [ ] **Step 4:** Zielone + `--filter=ValidationAttributeNames`.
- [ ] **Step 5:** Pint; commit `feat(change-log): add routes to inspect and undo change sets`.

### Task 6: Retencja snapshotów

**Files:**
- Create: `app/Console/Commands/PruneChangeLogCommand.php`
- Modify: `routes/console.php` (harmonogram dzienny, wzór `audit:prune`), `config/audit.php` (nowy klucz `change_log_retention_days` => `(int) env('CHANGE_LOG_RETENTION_DAYS', 90)`, obok `retention_days`), `.env.example`
- Test: `tests/Feature/ChangeLog/PruneChangeLogTest.php` (wzór: `tests/Feature/Console/PruneAuditLogsCommandTest.php`)

**Interfaces:**
- Produces: komenda `change-log:prune` (atrybuty `#[Signature]`/`#[Description]` jak `PruneAuditLogsCommand`), dni z `config('audit.change_log_retention_days')` — dla wpisów `created_at < now()-days` i `pruned_at IS NULL`: `before = null`, `after = null`, `pruned_at = now()`; metadane zostają; wypisuje liczbę.
- Produces: `UndoChangeEntry` odmawia wpisu z `pruned_at` (`refused`, powód „pruned”).

- [ ] **Step 1: Testy (czerwone):** `prunes snapshots older than 90 days and keeps metadata`; `keeps newer entries`; `is idempotent`; Review Focus 4 (cofnięcie wyczyszczonego wpisu → `refused`, rekord bez zmian); `the command is scheduled daily` (jak test harmonogramu `audit:prune`, jeśli istnieje).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja.
- [ ] **Step 4:** Zielone.
- [ ] **Step 5:** Pint; commit `feat(change-log): prune change snapshots after 90 days`.

### Weryfikacja końcowa (po Task 6)

- `make test` (pełny), `make test-mysql`, `make test-pgsql`, `make check`.
- Ręcznie w tinker/teście integracyjnym: zestaw „utwórz stronę + pozycję menu + zmień usługę”, cofnięcie całości, cofnięcie cofnięcia; sprawdzenie audytu (bez treści).
