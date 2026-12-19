# Lead magnety — plan wdrożenia

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Wiele materiałów do pobrania za zapis na newsletter, oferowanych pod artykułami (CTA) i na stronie materiału, za modułem `lead_magnets`.

**Architecture:** Nowy model `LeadMagnet` + rejestr próśb `LeadMagnetRequest` w module newslettera. Akcja `RequestLeadMagnet` rozgałęzia: nowy adres → dotychczasowe `Subscribe`, aktywny → mail `LeadMagnetDelivery`. `ConfirmSubscriber` wkłada linki do materiałów w istniejący mail `SubscriptionConfirmed`. `ArticleCta` dostaje opcjonalny `lead_magnet_id`.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia v3 + React (SSR), Pest, spatie/laravel-data + typescript-transformer, Wayfinder, Playwright.

**Spec:** `docs/superpowers/specs/2026-12-18-lead-magnets-design.md` (zaakceptowana 2026-12-18).

## Global Constraints

- Moduł `MODULE_LEAD_MAGNETS`, domyślnie `false`; działa tylko, gdy `Module::Newsletter` też jest włączony (`Module::LeadMagnets->isEnabled()` sprawdza oba).
- Migracje wyłącznie addytywne: `lead_magnets`, `lead_magnet_requests`, `article_ctas.lead_magnet_id`. Bez zmian w `newsletter_settings`, bez migracji danych.
- Obecny „Plik powitalny” (`lead_magnet_media_id`, `newsletter.download`) działa bez zmian niezależnie od modułu.
- Odpowiedź HTTP zapisu identyczna dla nowego, aktywnego, wypisanego i zablokowanego adresu.
- Limit ponownej wysyłki dla aktywnego: 10 minut od `last_sent_at` (stała `RequestLeadMagnet::RESEND_MINUTES = 10`).
- Podpisany link pobrania ważny `NewsletterLinks::VALID_DAYS` (7 dni).
- Pobranie tylko dla subskrybenta `active`, materiału `enabled`, pliku `hasPassedScan()` i istniejącej prośby.
- Ścieżka publiczna `/materials/{slug}` (konwencja angielskich segmentów jak `/articles`, `/services`; spec mówi `/materialy` — odstępstwo z konwencji repo), nazwa trasy `lead-magnets.show`; wersje językowe przez istniejący prefiks `localized.`.
- UI wyłącznie z publicznego API DS; bez nowych tokenów i wariantów.
- Bez nowych zależności. Jeden zbiorczy PR do `develop`, commit na zadanie, Conventional Commits po angielsku.
- Komendy tylko przez `make` (patrz AGENTS.md).

## Review Focus

1. Materiał wyłączony lub usunięty po wysłaniu maila: link pobrania daje 404, a nie 500 (test w zadaniu 3).
2. Subskrybent wypisany po otrzymaniu linku: pobranie 404 (test w zadaniu 3).
3. Slug z wielkimi literami / spacjami / już zajęty, i slug kolidujący ze stroną CMS `materials`: walidacja odrzuca (testy w zadaniu 4).
4. CTA wskazujące materiał wyłączony: dobór pomija je jak przy wyłączonym module (test w zadaniu 5).
5. Strona materiału w języku, w którym materiał nie ma treści: 404 (test w zadaniu 5).

---

### Task 1: Moduł, schemat i modele

**Files:**
- Modify: `config/modules.php`, `app/Enums/Module.php`, `.env.example`
- Create: migracja `create_lead_magnets_tables` (obie tabele) i `add_lead_magnet_to_article_ctas_table`
- Create: `app/Models/LeadMagnet.php`, `app/Models/LeadMagnetRequest.php`, factories obu
- Modify: `app/Models/ArticleCta.php`, `app/Models/NewsletterSubscriber.php`
- Test: `tests/Feature/LeadMagnets/LeadMagnetModelTest.php`

**Interfaces:**
- Produces: `Module::LeadMagnets` (`'lead_magnets'`); `LeadMagnet` (`slug`, `content` JsonArray `array<locale, array{title: string, description: string, cta_label: string}>`, `media_asset_id`, `cover_media_id`, `enabled`, `updated_by`; relacje `file(): BelongsTo<MediaAsset>`, `cover(): BelongsTo<MediaAsset>`, `requests(): HasMany`; `isDeliverable(): bool` = enabled && file?->hasPassedScan()); `LeadMagnetRequest` (`lead_magnet_id`, `newsletter_subscriber_id`, `source`, `requested_at`, `delivered_at`, `last_sent_at`, `first_downloaded_at`; immutable datetimes); `ArticleCta::leadMagnet(): BelongsTo`; `NewsletterSubscriber::leadMagnetRequests(): HasMany`.

- [ ] **Step 1: Testy** — `lead magnets are off by default and need the newsletter module` (`config(['modules.lead_magnets' => true, 'modules.newsletter' => false])` → `Module::LeadMagnets->isEnabled()` false; oba true → true); `deleting a subscriber removes their requests`; `deleting a media asset keeps the magnet without a file`; `one request per subscriber and magnet` (drugi insert → `UniqueConstraintViolationException`); `isDeliverable needs enabled and a scanned file`.
- [ ] **Step 2:** `make test ARGS='--filter=LeadMagnetModelTest'` → FAIL.
- [ ] **Step 3:** Migracje wg tabeli w spec (FK: media `nullOnDelete`, subskrybent i materiał `cascadeOnDelete`, `article_ctas.lead_magnet_id` `nullOnDelete`; unikalny indeks `(lead_magnet_id, newsletter_subscriber_id)`; `slug` unikalny `string(120)`). Modele przez `make artisan ARGS='make:model ... -f --no-interaction'`. `Module::isEnabled()` dla `LeadMagnets` zwraca `config(...) && self::Newsletter->isEnabled()`.
- [ ] **Step 4:** test → PASS; `make test-mysql ARGS='--filter=LeadMagnetModelTest'` → PASS.
- [ ] **Step 5:** pint, commit `feat(lead-magnets): add lead magnet module, tables and models`.

### Task 2: Prośba o materiał i dostarczenie

**Files:**
- Create: `app/Actions/LeadMagnets/RequestLeadMagnet.php`, `app/Notifications/Newsletter/LeadMagnetDelivery.php`
- Modify: `app/Actions/Newsletter/ConfirmSubscriber.php`, `app/Notifications/Newsletter/SubscriptionConfirmed.php`, `app/Services/Newsletter/NewsletterLinks.php`, `lang/{pl,en,de}/public.php`
- Test: `tests/Feature/LeadMagnets/RequestLeadMagnetTest.php`

**Interfaces:**
- Consumes: Task 1 modele; `Subscribe::handle(string $email, string $locale, string $source)`; `NewsletterMail` (z PR #276).
- Produces: `RequestLeadMagnet::handle(LeadMagnet $magnet, string $email, string $locale, string $source): void`; `NewsletterLinks::leadMagnet(NewsletterSubscriber $s, LeadMagnet $m): string` (trasa `lead-magnets.download`, parametry `subscriber`, `magnet` = slug); `LeadMagnetDelivery::__construct(LeadMagnet $magnet, string $downloadUrl, string $unsubscribeUrl)`; `SubscriptionConfirmed::__construct(string $unsubscribeUrl, ?string $downloadUrl, array $materials = [])` gdzie `$materials` to `list<array{title: string, url: string}>`.

- [ ] **Step 1: Testy** (`Notification::fake()`):
  - `a new address gets the confirmation and the requested magnet after confirming`: po `handle` → `ConfirmSubscription` wysłane, prośba z `delivered_at` null; po `ConfirmSubscriber::handle` → jeden `SubscriptionConfirmed` z `materials` zawierającym tytuł materiału, bez `downloadUrl` pliku powitalnego; `delivered_at` i `last_sent_at` ustawione; brak `LeadMagnetDelivery`.
  - `confirming without requests keeps the welcome file`: `materials === []`, `downloadUrl` jak dziś.
  - `an active reader gets the magnet at once`: `LeadMagnetDelivery` wysłany, brak `ConfirmSubscription`.
  - `a second request within ten minutes sends nothing, after ten it sends again` (`travel(11)->minutes()`).
  - `repeated requests do not push the window` (prośby w min. 0, 5, 9; w min. 11 mail wychodzi).
  - `the first sign-up source is magnet:{slug}` i nie nadpisuje źródła istniejącego subskrybenta.
  - `bounced, complained and unsubscribed readers go through a fresh confirmation`.
  - `a disabled magnet records nothing and sends nothing`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** `RequestLeadMagnet`: `updateOrCreate` prośby (`requested_at = now()`), potem gałąź wg statusu. Dla `active`: wysyłka tylko gdy `last_sent_at` null lub starsze niż `RESEND_MINUTES`; ustawia `last_sent_at`, `delivered_at ??= now()`. `LeadMagnetDelivery extends NewsletterMail`, `shouldSend` = subskrybent active && `$magnet->fresh()?->isDeliverable()`. `ConfirmSubscriber`: po aktywacji pobiera niedostarczone prośby z dostarczalnym materiałem; jeśli są → `materials` (tytuł w języku subskrybenta z fallbackiem na pierwszy dostępny) i `downloadUrl` null, oznacza prośby; inaczej dotychczasowe zachowanie. Teksty maili w `public.newsletter.mail.magnet.*` (PL/EN/DE).
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** commit `feat(lead-magnets): deliver requested materials by mail`.

### Task 3: Formularz publiczny i pobieranie

**Files:**
- Create: `app/Http/Controllers/LeadMagnets/LeadMagnetRequestController.php`, `app/Http/Controllers/LeadMagnets/LeadMagnetDownloadController.php`, `app/Http/Requests/LeadMagnets/StoreLeadMagnetRequest.php`
- Modify: `routes/front.php`, `lang/*/validation.php` (atrybuty), `tests/Feature/RoutesAuthTest.php`
- Test: `tests/Feature/LeadMagnets/LeadMagnetHttpTest.php`

**Interfaces:**
- Consumes: Task 2 `RequestLeadMagnet`, `NewsletterLinks::leadMagnet`.
- Produces: `POST /lead-magnet-requests` → `lead-magnets.store` (pola: `magnet` slug, `newsletter_email`, `newsletter_consent` accepted, `website` honeypot, `turnstile_token`, `source` in `article,page`); `GET /newsletter-subscriptions/{subscriber}/materials/{magnet:slug}` → `lead-magnets.download` (`signed`, `throttle:30,1`). Oba za `module:lead_magnets`.

- [ ] **Step 1: Testy:** `the answer is the same for new, active and unsubscribed addresses` (ten sam status, flash i brak błędów); `honeypot and failed turnstile record nothing`; `a disabled or unknown magnet is a validation error` (nie 500); `module off gives 404`; pobranie: OK dla active z prośbą (ustawia `first_downloaded_at`, drugie pobranie go nie zmienia), 404 bez prośby / po wypisie / materiał wyłączony / plik bez skanu / materiał usunięty; 403 przy zmienionym podpisie i po 7 dniach.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Kontroler zapisu jak `NewsletterSubscriptionController` (ten sam toast `public.newsletter.success`, `back()`), throttle `5,1`. Download jak `NewsletterActionController::download`.
- [ ] **Step 4:** PASS; `make test ARGS='--filter=RoutesAuthTest'` PASS.
- [ ] **Step 5:** commit `feat(lead-magnets): accept requests and serve signed downloads`.

### Task 4: Panel materiałów

**Files:**
- Create: `app/Http/Controllers/Admin/LeadMagnets/LeadMagnetController.php`, `app/Actions/LeadMagnets/SaveLeadMagnet.php`, `app/Http/Requests/Admin/LeadMagnets/SaveLeadMagnetRequest.php`, `app/Data/Admin/LeadMagnetData.php` (+ stats), `resources/js/pages/admin/lead-magnets/{index,form}.tsx`
- Modify: `routes/admin.php`, nawigacja panelu (tam gdzie wpis „Newsletter”), `lang/{pl,en,de}/admin.php`, `lang/*/validation.php`, policy newslettera (lub nowa `LeadMagnetPolicy` delegująca do niej)
- Test: `tests/Feature/Admin/LeadMagnetAdminTest.php`

**Interfaces:**
- Produces: trasy `admin.lead-magnets.{index,create,store,edit,update,destroy}` za `module:lead_magnets`; uprawnienia: zapis = `updateSettings` newslettera, odczyt = `viewAny` subskrybentów; statystyki w `index`: `requests`, `confirmed` (prośby z `delivered_at`), `downloads` (z `first_downloaded_at`) — jedno zapytanie `withCount`.

- [ ] **Step 1: Testy:** admin tworzy/edytuje/usuwa (audyt jak w innych zasobach); editor bez uprawnienia → 403 i brak zmian; slug: `Zły Slug`, duplikat i `materials`-kolizja z istniejącą stroną → błąd pola; plik musi być nie-obrazem z biblioteki, okładka obrazem; wymagany tytuł w domyślnym języku; liczniki w `index` zgadzają się z fixture (3 prośby, 2 potwierdzone, 1 pobranie); optimistic lock przez `expected_updated_at` jak w `SaveArticleCta`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Wzorzec 1:1 z `ArticleCtaController`/`SaveArticleCta` i stroną `admin/article-ctas`. Rezerwacja segmentu `materials` dla slugów stron CMS tam, gdzie repo rezerwuje `services`/`projects` (znajdź przez test strony z slugiem `services`).
- [ ] **Step 4:** PASS; `make artisan ARGS='typescript:transform --no-interaction'`, `make artisan ARGS='wayfinder:generate --with-form'`, `make npm ARGS='run types:check'`.
- [ ] **Step 5:** commit `feat(lead-magnets): manage materials in the admin panel`.

### Task 5: Strona materiału, CTA z materiałem i E2E

**Files:**
- Create: `app/Http/Controllers/LeadMagnets/PublicLeadMagnetController.php`, `app/Data/Content/LeadMagnetOfferData.php`, `resources/js/pages/lead-magnets/show.tsx`, prymityw `resources/js/design-system/primitives/lead-magnet-offer.tsx` (złożenie istniejących pól formularza, Turnstile i przycisku z `newsletter-signup.tsx`), `tests/e2e/lead-magnets.spec.ts`
- Modify: `routes/front.php`, `app/Actions/Content/BuildArticleExtras.php`, `app/Data/Content/ArticleCtaData.php`, publiczny komponent CTA artykułu, `app/Http/Requests/Admin/ArticleCtas/SaveArticleCtaRequest.php`, `app/Actions/ArticleCtas/SaveArticleCta.php`, `resources/js/pages/admin/article-ctas/form.tsx`, sitemap (dodać włączone materiały)
- Test: `tests/Feature/LeadMagnets/LeadMagnetPageTest.php`, rozszerzyć `tests/Feature/Content/ArticleCtaSelectionTest.php`, `tests/Feature/Admin/ArticleCtaTest.php`

**Interfaces:**
- Consumes: Task 3 `lead-magnets.store`; Task 4 dane materiału.
- Produces: `GET /materials/{slug}` → `lead-magnets.show` (SSR, meta title/description, OG z okładki); `LeadMagnetOfferData(slug, title, description, ctaLabel, coverUrl)`; `ArticleCtaData` + `?LeadMagnetOfferData $magnet` (gdy ustawione, `buttonLabel`/`url` mogą być puste).

- [ ] **Step 1: Testy:** strona: 200 z tytułem w pierwszym HTML SSR (`assertSee`), 404 dla wyłączonego, nieznanego, bez treści w języku, przy wyłączonym module; CTA: z materiałem zwraca `magnet`; materiał wyłączony lub moduł wyłączony → dobór bierze kolejne pasujące albo domyślne CTA (filtr w `cta()`, nie w renderze); admin CTA: tryb „materiał” nie wymaga `url`/`button_label`, wymaga włączonego `lead_magnet_id`; tryb „link” bez zmian.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Implementacja; komponent pokazuje stan sukcesu („Sprawdź skrzynkę”) w miejscu formularza. Teksty `public.lead_magnets.*` PL/EN/DE.
- [ ] **Step 4:** PASS; E2E `lead-magnets.spec.ts`: strona materiału → formularz → Mailpit potwierdzenie → klik → Mailpit mail z linkiem materiału → pobranie 200. `make e2e ARGS='lead-magnets'`.
- [ ] **Step 5:** commit `feat(lead-magnets): offer materials on their page and under articles`.

### Task 6: Pełne kontrole i PR

- [ ] `make check` → PASS; `make test-mysql` → PASS; `make e2e` (co najmniej spec lead magnetów i newslettera).
- [ ] Przegląd w przeglądarce: strona materiału (jasny/ciemny, 375 px), CTA pod artykułem, panel listy i formularza.
- [ ] Opis PR wg `.github/pull_request_template.md`: HIGH-RISK, odnośnik do zgody 2026-12-18, migracje addytywne, nowe trasy publiczne, kroki włączenia (`MODULE_LEAD_MAGNETS=true`).
