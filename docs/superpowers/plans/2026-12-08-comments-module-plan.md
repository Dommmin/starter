# Moduł komentarzy — plan implementacji

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Wyłączalne komentarze pod artykułami z jednym poziomem odpowiedzi, wzmiankami `@`, moderacją i powiadomieniami.

**Architecture:** Zwykły Laravel: model `Comment`, Actions dla procesów, `CommentPolicy`, moduł w `config/modules.php` z bramką `module:comments`. Strona artykułu dostaje jeden zagnieżdżony prop `comments`; UI to nowe prymitywy DS.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia v3 + React, spatie/laravel-permission, spatie/laravel-data, Wayfinder, Pest, Playwright. Bez nowych zależności.

**Spec:** [projekt komentarzy](../specs/2026-12-08-comments-module-design.md). Sekcja „Doprecyzowania po recenzji” ma pierwszeństwo.

## Global Constraints

- Gałąź `feat/comments` od `feat/markdown-content`. Nigdy `main`/`develop`; bez pusha.
- Komendy tylko przez `make`. Po zmianie PHP: `make composer ARGS='exec pint -- --dirty --format agent'`. Przed składnią zależną od pakietu: Boost `search-docs` (gdy serwer nie działa: Context7).
- `MODULE_COMMENTS` domyślnie `false`. Wyłączony: 404 na trasach, brak panelu, formularza i maili; dane zostają.
- Treść: zwykły tekst, `max:2000`. Wątki: jeden poziom. Statusy: `pending`, `approved`, `hidden`.
- Uprawnienia: `comments.view_any`, `comments.moderate`, `comments.delete`. Admin i editor wszystkie, viewer tylko `view_any`.
- Żaden publiczny payload nie zawiera adresu e-mail ani konta, które nie ma widocznego komentarza w tej dyskusji.
- UI tylko prymitywami DS (ADR-019), semantyczne tokeny, bez nowych tokenów; katalogi en/pl/de (gate parytetu).
- Zgody HIGH-RISK z 2026-12-08 obejmują dokładnie: tabele `comments`, `comment_mentions`, kolumny `articles.comments_enabled`, `users.comment_notifications`, trzy uprawnienia, publiczną rejestrację. Inna zmiana schematu = stop i pytanie.
- Każde zadanie kończy: wskazane testy zielone → `make test` zielone → commit tylko plików zadania.

## Review Focus

1. `parent_id` z innego artykułu, języka albo komentarza ukrytego/usuniętego → błąd pola, nic nie zapisane (zadanie 2).
2. Podwójne wysłanie tej samej treści w 60 s → jeden komentarz, jeden mail (zadanie 2).
3. Treść z samych spacji/znaków sterujących odrzucona; 2000 znaków `ż` przyjęte; nowe linie zachowane (zadanie 2).
4. Identyfikatory wzmianek spoza dyskusji → po cichu pominięte, bez maila (zadanie 2).
5. Artykuł wycofany po dodaniu komentarzy → dodawanie 404, panel moderacji działa, mail nie prowadzi na 404 (zadania 2 i 4).

---

### Task 1: Dane, moduł i uprawnienia

**Files:**
- Create: migracje (`create_comments_tables`, `add_comment_columns`, `sync_comment_permissions` wzorem `2026_12_07_210113_*`), `app/Enums/CommentStatus.php`, `app/Models/Comment.php`, `database/factories/CommentFactory.php`, `database/seeders/CommentSeeder.php`, `app/Policies/CommentPolicy.php`
- Modify: `app/Enums/Module.php`, `config/modules.php`, `.env.example`, `app/Enums/Permission.php`, `app/Enums/UserRole.php`, `app/Models/Article.php`, `app/Models/User.php`, `database/seeders/DatabaseSeeder.php` (seeder tylko przy włączonym module), `tests/Feature/ModuleToggleTest.php`, `tests/Feature/PermissionMatrixTest.php`
- Test: `tests/Feature/Comments/CommentPermissionTest.php`

**Interfaces — Produces:**
- `comments`: `article_id` (cascade), `locale` string(10), `user_id` null (`nullOnDelete`), `parent_id` null (self, cascade), `body` text null, `status` string(16), `deleted_at`, timestamps; indeks `(article_id, locale, parent_id, status)`.
- `comment_mentions`: `comment_id`, `user_id` (obie cascade), unikalna para.
- `articles.comments_enabled` bool `true`; `users.comment_notifications` bool `true`.
- `Module::Comments`; `CommentStatus::{Pending,Approved,Hidden}`; `Comment` z relacjami `article`, `author`, `parent`, `replies`, `mentions`; **bez** traitu `SoftDeletes` (`deleted_at` to jawny znacznik zaślepki).
- `CommentPolicy`: `viewAny(User)`, `moderate(User, Comment)`, `delete(User, Comment)` (uprawnienie **lub** własny komentarz). Wszystkie `false` przy wyłączonym module.

- [ ] **Step 1: Test**
```php
test('role grant exactly the comment permissions of the design', function () {
    $comment = Comment::factory()->create();
    expect(User::factory()->editor()->create()->can('moderate', $comment))->toBeTrue()
        ->and(User::factory()->viewer()->create()->can('viewAny', Comment::class))->toBeTrue()
        ->and(User::factory()->viewer()->create()->can('moderate', $comment))->toBeFalse()
        ->and(User::factory()->create()->can('delete', $comment))->toBeFalse()
        ->and($comment->author->can('delete', $comment))->toBeTrue();
});
test('a disabled module denies every ability', function () {
    config(['modules.comments' => false]);
    expect(User::factory()->admin()->create()->can('viewAny', Comment::class))->toBeFalse();
});
```
(`beforeEach`: `config(['modules.comments' => true])`.)
- [ ] **Step 2:** `make test ARGS='--filter=CommentPermission'` → FAIL.
- [ ] **Step 3:** Implementacja według Interfaces. W `ModuleToggleTest` ustaw `modules.comments => true`, żeby `disabledModules` zostało `['faq']`. Wygeneruj typy TS.
- [ ] **Step 4:** filtr zielony, `make test` zielone; `make test-mysql` i `make test-pgsql` (nowe migracje).
- [ ] **Step 5:** Commit `feat(comments): add the data model, module switch and permissions`.

### Task 2: Dodawanie i usuwanie

**Files:**
- Create: `app/Actions/Comments/{PostComment,DeleteComment,EraseUserComments}.php`, `app/Http/Controllers/Comments/CommentController.php`, `app/Http/Requests/Comments/StoreCommentRequest.php`, `app/Repositories/Comments/CommentRepository.php`, `app/Observers/UserCommentObserver.php`
- Modify: `routes/front.php`, `app/Providers/AppServiceProvider.php` (limiter `comments`: 5/min na użytkownika), `app/Models/User.php`
- Test: `tests/Feature/Comments/{PostCommentTest,DeleteCommentTest}.php`

**Interfaces — Produces:**
- Trasy: `POST /articles/{slug}/comments` (`comments.store`), `DELETE /comments/{comment}` (`comments.destroy`); middleware `module:comments`, `auth`, `verified`, na store też `throttle:comments`.
- Wejście store: `body`, `parent_id?`, `mentions?` (array int, max 10), `website` (pułapka: wypełnione → odpowiedź jak sukces, bez zapisu).
- `PostComment::handle(Article, string $locale, User, string $body, ?Comment $parent, array $mentionIds): Comment`
- `DeleteComment::handle(Comment): void`; `EraseUserComments::handle(User): void`
- `CommentRepository::participantIds(Article, string $locale): list<int>`, `isTrusted(User): bool`

Reguły: status `approved`, gdy `isTrusted` (≥1 `approved` i 0 `hidden`) albo autor ma `comments.moderate`; inaczej `pending`. Odpowiedź na odpowiedź dostaje `parent_id` jej rodzica. Usunięcie: bez odpowiedzi kasuje wiersz; z odpowiedziami `body = null`, `user_id = null`, `deleted_at = now()`. Kasowanie ostatniej odpowiedzi kasuje też pustą zaślepkę. `EraseUserComments` wywołuje obserwator `User::deleting`, więc obejmuje `DeleteUser` i `ProfileController::destroy`.

- [ ] **Step 1: Testy** (każda odmowa sprawdza też `Comment::count()` i `Notification::assertNothingSent()`):
```php
test('guest, unverified, disabled module, closed article and draft translation cannot post');   // 302 login / 302 verify / 404 / 403 / 404
test('a first comment waits and a trusted account publishes at once');   // pending → po approve kolejny approved
test('a hidden comment sends the account back to the queue');            // pending
test('a reply to a reply joins the same thread');                        // parent_id === $root->id
test('a parent from another article, locale or a hidden one is rejected'); // assertSessionHasErrors('parent_id')
test('the same body twice within a minute is stored once');              // count 1
test('blank and control-only bodies fail, 2000 multibyte characters and newlines survive');
test('mentions outside the discussion are dropped');                     // mentions()->count() === 0
test('the honeypot stores nothing');
test('only the author or a moderator can delete');                       // obcy: 403, wiersz nietknięty
test('deleting a replied comment leaves an empty placeholder');          // body null, user_id null, replies zostają
test('both account deletion paths erase the comments');                  // route profile.destroy i DeleteUser
```
- [ ] **Step 2:** `make test ARGS='--filter=Comment'` → FAIL.
- [ ] **Step 3:** Implementacja; `PostComment` w transakcji.
- [ ] **Step 4:** filtr i `make test` zielone.
- [ ] **Step 5:** Commit `feat(comments): let verified readers post and delete comments`.

### Task 3: Odczyt publiczny i UI

**Files:**
- Create: `app/Data/Comments/{CommentData,ArticleCommentsData,MentionSuggestionData}.php`, `app/Actions/Comments/BuildArticleComments.php`, `app/Http/Controllers/Comments/CommentParticipantController.php`, `resources/js/design-system/primitives/{comment-thread,comment-item,comment-form,mention-textarea}.tsx` z testami dostępności
- Modify: `PublicArticleController::show`, `PublicArticleData`, `resources/js/pages/articles/show.tsx`, `resources/js/design-system/primitives/index.ts`, `lang/{en,pl,de}/public.php`, `bundle-budget.json`, `docs/foundation/{13-component-registry,05-design-system-and-frontend}.md`
- Test: `tests/Feature/Comments/ArticleCommentsPageTest.php`

**Interfaces — Consumes:** `CommentRepository`, trasy z zadania 2.
**Produces:**
- `CommentData{int $id; ?string $authorName; ?string $body; string $createdAt; string $state /* visible|pending|hidden|deleted */; bool $canDelete; CommentData[] $replies}` — `body` i `authorName` są `null` dla `hidden` i `deleted`.
- `ArticleCommentsData{CommentData[] $items; int $total; bool $hasMore; bool $open; bool $canPost; ?string $loginUrl; ?string $registerUrl; ?string $storeUrl; ?string $participantsUrl}`
- `PublicArticleData::$comments: ?ArticleCommentsData` (`null` przy wyłączonym module i w podglądzie admina).
- `GET /articles/{slug}/comments/participants` (`comments.participants`; middleware jak store + `throttle:60,1`) → `[{id, name}]`.

20 wątków na porcję, od najstarszych; „pokaż więcej” przez częściowe przeładowanie z `?comments=N`. `pending` widzi tylko autor. Ukryty komentarz bez odpowiedzi nie trafia do payloadu.

- [ ] **Step 1: Testy**
```php
test('visitors see approved comments and placeholders only');            // pending cudzy nieobecny
test('the author sees their own pending comment');
test('the payload never contains an email address');                     // json strony i participants bez '@'
test('participants list only authors of visible comments');              // bez created_by artykułu
test('a disabled module sends no comments prop and 404 on participants');
test('a closed article shows comments without a form');                  // open false, storeUrl null
test('the page runs a constant number of comment queries');              // 3 vs 30 wątków, ta sama liczba
```
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Backend do zielonych testów.
- [ ] **Step 4:** Brief UI według `.agents/skills/foundation-ui/references/design-craft.md`, potem prymitywy: stany pusty, wysyłanie, błąd przy polu, oczekujący; podpowiedzi `@` jako `React.lazy` ładowane po fokusie (dodaj do `lazyModules`); mobile, klawiatura, light/dark; demo w design systemie.
- [ ] **Step 5:** Dodaj `resources/js/pages/articles/show.tsx` do `publicPages`. `make assets` i `make npm ARGS='run check:budget'` → PASS. **Ponad 400 KB: stop i pytanie do właściciela**, bez podnoszenia limitu.
- [ ] **Step 6:** `make check`, `make npm ARGS='run check:ui-contract'`; screenshoty mobile i desktop w obu motywach; po vitest restart vite przed oceną.
- [ ] **Step 7:** Commit `feat(comments): show threads and the comment form on articles`.

### Task 4: Powiadomienia

**Files:**
- Create: `app/Notifications/{CommentReplied,CommentMentioned,CommentAwaitingModeration}.php` (wzór: `AccountInvitation` — queued, `afterCommit`, `tries 3`, język odbiorcy), `app/Actions/Comments/NotifyAboutComment.php`
- Modify: `PostComment`, `ProfileController`, `ProfileUpdateRequest`, `resources/js/pages/settings/profile.tsx`, `lang/{en,pl,de}/{public,settings}.php`
- Test: `tests/Feature/Comments/CommentNotificationTest.php`

**Interfaces — Produces:** `NotifyAboutComment::published(Comment): void`, `::pending(Comment): void`.

Odbiorcy: autor wątku (odpowiedź) i wzmiankowani; jeden mail na osobę (odpowiedź wygrywa), nigdy do samego autora, tylko przy `comment_notifications`. Oczekujący: konta z `comments.moderate`. `published` wywołuje tylko utworzenie jako `approved` i przejście `pending → approved`; przywrócenie z `hidden` nic nie wysyła. Brak widocznego tłumaczenia artykułu → brak maila do czytelników. Przełącznik w profilu widoczny tylko przy włączonym module.

- [ ] **Step 1: Testy**
```php
test('a reply notifies the thread author once even when also mentioned'); // assertSentToTimes(..., 1)
test('nobody is notified about their own comment or after opting out');
test('a pending comment notifies moderators and no reader');
test('an unpublished article sends no reader mail');
```
- [ ] **Step 2:** FAIL. - [ ] **Step 3:** Implementacja. - [ ] **Step 4:** `make test` zielone.
- [ ] **Step 5:** Commit `feat(comments): email replies, mentions and pending comments`.

### Task 5: Panel

**Files:**
- Create: `app/Http/Controllers/Admin/Comments/CommentModerationController.php`, `app/Http/Requests/Admin/Comments/ListCommentsRequest.php` (`ListQuery`), `app/Actions/Comments/ModerateComment.php`, `resources/js/pages/admin/comments/index.tsx` z testem dostępności
- Modify: `routes/admin.php`, `resources/js/layouts/admin-layout.tsx`, enum `AuditAction` (`comment.approved|hidden|deleted`), `ListAdminUsersRequest` i `resources/js/pages/admin/users/index.tsx` (filtr `role`: all|admin|editor|viewer|none), `ArticleInputRules`, `CreateArticle`, `UpdateArticle`, `DuplicateArticle`, formularze artykułu (checkbox `comments_enabled`), `lang/{en,pl,de}/admin.php`, `docs/panel/README.md`
- Test: `tests/Feature/Admin/CommentModerationTest.php`

**Interfaces — Consumes:** `NotifyAboutComment::published`, `DeleteComment`.
**Produces:** `admin.comments.index` (GET), `admin.comments.approve`, `admin.comments.hide` (PATCH), `admin.comments.destroy` (DELETE), wszystkie `module:comments`; `ModerateComment::approve(Comment, User): void`, `::hide(Comment, User): void`. Lista: domyślnie `status=pending`, filtry `pending|approved|hidden|all`, szukanie po treści.

- [ ] **Step 1: Testy**
```php
test('viewer lists but cannot moderate, reader without role gets 403');  // status bez zmian
test('approving publishes, notifies and writes an audit entry');         // bez treści komentarza w audycie
test('hiding then restoring sends no second mail');
test('a disabled module returns 404 in the panel');
test('the users list filters accounts without a role');
test('an article saves the comments switch and a copy keeps it');
```
- [ ] **Step 2:** FAIL. - [ ] **Step 3:** Implementacja wzorem ekranów list panelu (loading/empty/error, potwierdzenie przy usuwaniu).
- [ ] **Step 4:** `make check`, `check:ui-contract`, `make generator-smoke`.
- [ ] **Step 5:** Commit `feat(comments): moderate comments in the panel`.

### Task 6: Diagnostyka, E2E, dokumentacja

**Files:**
- Modify: `app/Console/Commands/OpsDoctorCommand.php`, `compose.e2e.yaml` (`MODULE_COMMENTS=true`), `PrepareE2eCommand` (zweryfikowany czytelnik bez roli), `docs/foundation/{02-security-and-access,16-new-client-runbook,20-starter-modules-and-blog-migration}.md`
- Create: `tests/e2e/comments.spec.ts`; test w `tests/Feature/Console/`

- [ ] **Step 1: Test** `the doctor warns when comments are on and registration is off` — warunek przez `Features::enabled(Features::registration())`, ostrzeżenie nie zmienia kodu wyjścia. Implementacja.
- [ ] **Step 2:** E2E: czytelnik dodaje komentarz (oczekuje) → admin zatwierdza → gość go widzi → czytelnik odpowiada, odpowiedź widoczna od razu. Konto czytelnika jest przygotowane, bez przechodzenia rejestracji i maila (to pokrywają testy `tests/Feature/Auth`). Dodaj artykuł do `hydration.spec.ts`.
- [ ] **Step 3:** `make e2e` → PASS.
- [ ] **Step 4:** ADR w dokumencie 02 (rejestracja czytelników, zakres danych, usuwanie), runbook (włączenie modułu), status 1.3 w dokumencie 20.
- [ ] **Step 5:** `make check`, `python3 -m unittest discover -s tests/ai`; commit `docs(comments): document and verify the comments module`.
