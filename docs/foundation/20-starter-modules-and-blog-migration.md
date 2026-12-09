# 20 — Moduły startera i migracja bloga (plan)

Stan na: 2026-12-07. Status: **zatwierdzony kierunek, w realizacji**.
Decyzje właściciela z 2026-12-07 są wiążące dla tego planu.

## Cel

Starter jest **bazowym produktem dla wszystkich nowych aplikacji klientów**.
Blog (dominik-dev.pl) zostaje przeniesiony na starter dopiero po uzupełnieniu
startera o brakujące moduły — blog jest pierwszym konsumentem i poligonem
weryfikującym (możliwości, szybkość wdrażania zmian, elastyczność).

Kolejność: **0. aktualizacja → 1. brakujące moduły w starterze → 2. migracja bloga**.

## Decyzje właściciela (2026-12-07)

1. Do startera włączamy `spatie/laravel-permission` (zamiast statycznego enuma ról).
2. Treści bloga przenosimy **wyłącznie z bazy danych** — bez migracji contentowych
   (blog ma ~45 migracji publikujących posty; nie przenosimy ich).
3. Starter przyjmuje **konwencję markdown bloga** — rendering tekstu artykułów
   ma wyglądać jak na blogu (pipeline react-markdown + rehype/shiki jest
   określany jako „rewelacyjny").
4. **Komentarze jako moduł z opcją wyłączenia** (nie każdy klient chce komentarzy).
5. Moduł **like/dislike** dla artykułów i komentarzy.
6. Komentarze: **odpowiedzi na inny komentarz** (wątki) oraz **oznaczanie
   innych osób** (wzmianki @).
7. Najpierw aktualizacja startera do najnowszych wersji (Inertia, vite-plus,
   upstream starter kit); toast UI z upstreamu — starter już go ma
   (`use-flash-toast` + prymityw `notify`, od 2026-04 upstream).

## Faza 0 — aktualizacja zależności i sync upstream (zrealizowana 2026-12-07)

Gałąź: `build/deps-update-2026-12`.

| Pakiet | Było | Cel |
| --- | --- | --- |
| inertiajs/inertia-laravel | 3.5.2 | 3.8.0 |
| @inertiajs/react, @inertiajs/vite | 3.9.1 | 3.11.0 |
| vite-plus | 1.3.0 | 1.8.0 |
| vite (alias @voidzero-dev/vite-plus-core) | 1.3.0 | 8.3.8001 |
| @vitejs/plugin-react | 6.1.x | ^6.2 (compiler: true — Oxc) |
| React Compiler | babel-plugin-react-compiler + @rolldown/plugin-babel | oxc-transform-react (jak upstream) |
| laravel/framework, fortify, horizon, wayfinder, pest, larastan, pint, boost | 13.38 / 1.41 / 5.50 / 0.1.23 / 5.3.3 / 3.13 / 1.32 / 2.10.3 | najnowsze w ramach constraints |

Zmiany upstream do przyjęcia (poza zależnościami):

- `vite.config.ts`: `react({ compiler: true })` zamiast pluginu babel;
  `fmt.sortTailwindcss.stylesheet` (zamiast `entryPoint`) — zachować lokalne
  rozszerzenia (fonty, treeshake prymitywów, SSR noExternal, guardy VITEST,
  konfiguracja Docker/HMR).
- `config/database.php`: `array_filter(..., fn ($value) => $value !== null)`
  (sync skeleton z 2026-12-02).
- `public/.htaccess`: flaga `NE` przy regule trailing-slash (jw.).
- **HIGH-RISK (wymaga jawnej zgody):** lowercase emaila przy aktualizacji
  profilu (zgodność z Fortify) + reguła `Unique` w PHPDoc
  `ProfileValidationRules`.
- Pomijamy: fix Chisel 2FA (Chisel nieużywany w kodzie aplikacji), palety
  OKLCH Vue/Svelte (nie dotyczą Reacta).

Bramki po aktualizacji (wykonane 2026-12-07):

- `make check`: vp check (366 plików), vitest **456 testów**, tsc, i18n gate
  (23 testy / 11 395 asercji), Pint (688 plików), PHPStan 2.4 **0 błędów**,
  Pest **1058 testów / 18 055 asercji** — PASS.
- `make assets` (build klienta + SSR na vite-plus 1.8 / Oxc) — PASS.
- `make generator-smoke` (7 zasobów, PHPStan + 188 testów + tsc + build
  + ui-contract na wygenerowanym kodzie) — PASS.
- `check:ui-contract` — PASS po zatwierdzonej przez właściciela aktualizacji
  hasha wyjątku DS-EXC-UPSTREAM-COMPONENTS-USER-INFO (oxfmt 1.8 zmienił
  wyłącznie kolejność klas Tailwind w jednym wierszu).
- `check:budget` — PASS z ostrzeżeniem (nieblokuje): największy chunk
  `app-*.js` 139,5 KB gzip > próg ostrzeżenia 115 KB; entry JS 149,1 KB.
  Do analizy składu chunka przy okazji modułów z fazy 1.
- `make e2e`: **15/15 PASS** — auth setup, artykuły (bilingual publish,
  scheduling), hydratacja SSR bez mismatchy we wszystkich locale publicznych,
  journeys (home SEO, kontakt, 404, publikacja strony, 403 edytora,
  password confirmation), zarządzanie użytkownikami, web-vitals
  (LCP 1520/1472 ms, CLS 0.021/0 — w budżetach).

Naprawy po aktualizacji (przyczyny, nie obejścia):

- PHPStan 2.4 / Larastan 3.16: usunięty redundantny `is_string` w
  `UserRoleCommand`, zawężony PHPDoc `rules()` w `SaveContactFormRequest`
  (`array<int, mixed>` zamiast `list<mixed>`), uproszczony warunek null
  w `ImportSorter`.
- oxfmt z vite-plus 1.8: przeformatowane ~80 prymitywów DS (`vp check --fix`),
  wyłącznie formatowanie.
- npm: regeneracja `package-lock.json` (stary lock z vite-plus 1.3 blokował
  ERESOLVE); wolumen `node_modules` odtworzony od zera.
- Kolizje portów z blogiem (`blog_vite` 5173, `blog_mailpit` 8025):
  kontenery dev bloga zatrzymane za zgodą właściciela (`docker start`
  przywraca).

## Faza 1 — brakujące moduły w starterze

Każdy moduł: generator CRUD gdzie pasuje, prymitywy DS (ADR-019), katalogi
i18n en/pl/de z gate'em parytetu, polityki + testy odmowy, dokumentacja panelu.
Moduły oznaczone „wyłączalny" mają przełącznik w ustawieniach strony
(`SiteSetting`) i/lub per-artykuł; wyłączenie usuwa UI, route'y i kolejkę.

### 1.1 Role i uprawnienia — spatie/laravel-permission (HIGH-RISK)

**Status: zrealizowana 2026-12-07** (gałąź `feat/spatie-permissions`, oparta na
HEAD `build/deps-update-2026-12`; niewypchnięta, bez commita). Decyzja:
[ADR-024](02-security-and-access.md#adr-024-role-i-uprawnienia-w-bazie-spatielaravel-permission).

- Zrealizowane: `spatie/laravel-permission` 8.6.0, role i uprawnienia w DB,
  zamknięty zestaw `App\Enums\Permission`, `RolePermissionSeeder` (idempotentny),
  migracja z backfillem `users.role` i migracja usuwająca kolumnę `users.role`
  (stara migracja `add_role_to_users_table` usunięta za zgodą właściciela).
- Polityki sprawdzają uprawnienie per operacja przez `User::hasPermission()`;
  default-deny i testy odmowy zachowane (`PermissionMatrixTest`, `ViewerRoleTest`).
- Rozstrzygnięcie zakresu panelu: **stały zestaw trzech ról z seeda, bez edytora RBAC**.
  Zmiana zakresu roli to zmiana kodu + ponowne uruchomienie seedera.
- Zaktualizowane: `docs/foundation/02-security-and-access.md` (ADR-009, ADR-024),
  `.ai/rules/security-auth.md`, `docs/foundation/01-architecture-and-modularity.md`,
  `docs/foundation/07-package-decision-record.md`, `docs/panel/README.md`,
  `compose.e2e.yaml`.
- Uwaga: w `local` każdy zalogowany user ma pełne prawa — testy ról na `e2e`/stagingu.

### 1.2 Konwencja markdown (z bloga) — treść artykułów i stron

**Status: zrealizowana 2026-12-08** (gałąź `feat/markdown-content`; niewypchnięta,
bez commita na `main`/`develop`). Kierunek zatwierdzony przez właściciela:
**podejście A** — markdown jest formatem docelowym, a Tiptap zostaje jako widok
nad tym samym stringiem. Kolumna `body_markdown` jest addytywna, istniejący JSON
zostaje bez konwersji, a render publiczny wybiera format po zapisanym tłumaczeniu.
Decyzje: [ADR-025](02-security-and-access.md#adr-025-treści-markdown--referencje-sprawdzane-przy-zapisie-sanityzacja-przy-renderze),
prymitywy: [ADR-019](05-design-system-and-frontend.md#prymitywy-markdown--2026-12-08),
paczki: [07](07-package-decision-record.md#uzupełnienie-2026-12-08-renderowanie-i-edycja-markdown).

- Kolumna `body_markdown` w tłumaczeniach stron i artykułów; snapshoty, duplikacja,
  eksport, dane demo, podgląd admina i dane publiczne uwzględniają markdown.
- Render publiczny: `ContentBody` → `MarkdownContent` (react-markdown, remark-gfm,
  rehype: slug, autolink, highlight, sanitize) w SSR i po hydratacji.
- Edytor: `MarkdownField` z trybem źródła i wizualnym (Tiptap + `@tiptap/markdown`)
  oraz strażnikiem round-tripu; `ResourceForm` i generator `app:make-resource` mają
  typ pola `markdown`.
- Asystenci: tłumaczenie po segmentach markdown, SEO z surowego markdownu; raport
  jakości zgłasza brakujące referencje `media:`.
- Testy: Pest (reguła, usługi, ekrany publiczne, generator), testy prymitywów,
  e2e artykułu z markdown i hydratacji; `make generator-smoke` obejmuje pole markdown.
- Świadomie poza zakresem 1.2: konwersja istniejących dokumentów Tiptap do markdown
  (wymaga osobnej decyzji właściciela i migracji danych).

Plan z 2026-12-07 (zrealizowany w wariancie A):

- Body artykułów/stron: **markdown w DB** zamiast Tiptap JSON.
- Rendering: pipeline bloga jako prymityw DS (`article-body` / `markdown`):
  react-markdown + remark-gfm + rehype (shiki/highlight.js, slug nagłówków,
  autolink, sanitize), typografia, bloki kodu z podświetlaniem, tabele.
  SSR renderuje ten sam pipeline (treść w pierwszym HTML).
- Edytor: markdown (jak blog: @uiw/react-md-editor lub DS textarea + podgląd);
  zamknięta schema Tiptap ustępuje miejsca sanityzacji markdown
  (rehype-sanitize + walidacja po stronie serwera).
- Wpływ: stubs generatora (typ pola `richtext` → `markdown`),
  `app/Rules/RichTextDocument.php`, `app/Services/Content/RichTextRenderer.php`,
  zależności `ueberdosis/tiptap-php` + `@tiptap/*` (do usunięcia lub zawężenia),
  reguła security (closed schema → sanityzacja markdown), ADR-019 (nowe prymitywy).
- **Spike przed wdrożeniem:** konwersja 3–5 realnych postów bloga
  (w tym z blokami kodu i surowym HTML) na docelowy format + walidacja.
- Otwarte: pełne zastąpienie Tiptap vs tryb hybrydowy (rekomendacja: pełne
  zastąpienie dla treści CMS — jedna konwencja jak na blogu).

### 1.3 Moduł komentarzy (wyłączalny)

**Status: zrealizowana 2026-12-08** (gałąź `feat/comments`; niewypchnięta, bez review człowieka).
Zakres według [projektu](../superpowers/specs/2026-12-08-comments-module-design.md) i ADR-026, który
zmienia dwa punkty kierunku poniżej: komentują tylko zalogowani (bez przełącznika dla gości), a włączanie
to `MODULE_COMMENTS` + przełącznik artykułu (bez ustawienia w panelu). Powiadomienia tylko mailem.
Import komentarzy z bloga należy do fazy 2.

- Włączanie: globalnie (ustawienia strony) + per artykuł.
- **Wątki:** odpowiedzi na komentarz (`parent_id`, zagnieżdżenie lub
  płaska lista z cytatem — decyzja projektowa DS).
- **Wzmianki @:** autocomplete użytkowników, zapis wzmianek, powiadomienia
  (mail/in-app) dla oznaczonych.
- Moderacja w panelu (ukrywanie/usuwanie, kolejka), polityki: kto może
  komentować (blog: tylko zalogowani; starter: konfigurowalne gość/zalogowany).
- Prymitywy DS: lista komentarzy, formularz, wątek; stany loading/empty/error.
- Testy odmowy dla wszystkich endpointów uprzywilejowanych.

### 1.4 Moduł reakcji like/dislike (wyłączalny)

**Status: zrealizowana 2026-12-08** (gałąź `feat/reactions`, czeka na review człowieka). Zakres według
[projektu](../superpowers/specs/2026-12-08-reactions-module-design.md) i ADR-027.

- Polimorficzne reakcje: artykuły i komentarze (jedna tabela `reactions`).
- Jeden głos na użytkownika na obiekt; zmiana/kasowanie głosu; liczniki.
- Goście: brak głosowania (lub fingerprint — decyzja później).
- UI: prymityw DS (przyciski z licznikami, stan aktywny), optymistyczne
  aktualizacje Inertia z rollbackiem.

### 1.5 Moduł newslettera (z bloga)

**Status: zrealizowana 2026-12-08** (gałąź `feat/newsletter`, bez review człowieka). Zakres według
[projektu](../superpowers/specs/2026-12-08-newsletter-module-design.md) i ADR-028. Odstępstwa od
listy niżej: bez SDK (klient HTTP Laravela), bez tagów, ustawienia w osobnej tabeli
`newsletter_settings` zamiast `SiteSetting`.

- MailerLite SDK: double opt-in (lokalny subskrybent + sync), token
  potwierdzenia, podpisany unsubscribe, webhook MailerLite (weryfikacja
  podpisu), broadcast nowego posta (joby + maile), lead magnet.
- Panel: subskrybenci (lista, sync, usuwanie), tagi, ustawienia (klucze API).
- GDPR: kolumny zgód, eksport/usuwanie danych użytkownika.
- Ustawienia runtime w `SiteSetting` (odpowiednik blogowych spatie/settings).

### 1.6 Rewizje artykułów (z bloga)

- Historia zmian treści, widok diff (line-diff), przywracanie rewizji.
- Integracja z istniejącym wykrywaniem konfliktów (optimistic locking).

**Wdrożone (2026-12-08):** historia i przywracanie były już w starterze (strony
i artykuły, 20 ostatnich wersji). Dodany widok „Pokaż zmiany”: porównuje
wybraną wersję z zapisaną treścią (tytuł, zajawka, opis meta, treść, sekcje,
układ); sama zmiana formatowania jest nazwana, nie pokazywana wiersz po
wierszu. Odczyt wymaga `update` na rekordzie. Bez migracji i zależności.

### 1.7 Wyszukiwanie / autocomplete (z bloga, opcjonalnie)

Status: **wdrożone 2026-12-09** (PR #190, `develop`). Zależność `laravel/scout` ^11.11
została zaakceptowana przez właściciela; driver `database`, bez Typesense i bez migracji.

- Publiczna wyszukiwarka stron, artykułów, projektów i usług: podpowiedzi w trakcie
  pisania (`/search/suggestions`, JSON) i strona wyników SSR (`/search`), prymityw
  `SiteSearch` w nagłówku (lazy chunk, budżet bundla bez zmian), przełącznik
  `MODULE_SEARCH` (domyślnie włączony), limit `throttle:search` 60/min na IP.
- Scout `DatabaseEngine` zapytuje prawdziwe tabele przez `LIKE`; nie ma indeksu do
  synchronizacji. Szukane są tytuł, meta i `body_markdown`; treść wyłącznie z edytora
  rich-text nie jest przeszukiwana. Zapytania nie są logowane.
- Wymiana na Meilisearch/Typesense: `SCOUT_DRIVER`, usługa, `shouldBeSearchable` i
  filtrowanie opublikowanych rekordów w indeksie (dziś filtr jest w zapytaniu).
- Niezweryfikowane: akceptacja wizualna człowieka (360 px, dark, klawiatura).

### 1.8 OG images (z bloga)

- Generowanie obrazów 1200×630 dla artykułów; blog używa Imagick —
  starter ma Intervention Image 4 (preferowane, bez ext-imagick w runtime).
- Job + komenda, storage w DAM.

**Wdrożone (2026-12-08):** obraz 1200×630 (nazwa strony i tytuł) dla
opublikowanych artykułów **bez okładki**; wybrana okładka wygrywa. Rysuje GD
z FreeType (bez Imagick i nowych pakietów), font Instrument Sans (OFL) leży w
`resources/fonts/og`. Odstępstwo od planu (decyzja właściciela 2026-12-08):
pliki trafiają na dysk publiczny `og/articles`, nie do DAM. Powstają jobem po
publikacji i zmianie tytułu, a `og:generate` (też codziennie z harmonogramu)
uzupełnia brakujące, np. po zmianie nazwy strony. Wyłącznik `SEO_OG_IMAGES`.
Serwer: `php -r "var_dump(function_exists('imagettftext'));"` musi dać `true`,
inaczej zostaje domyślny obrazek strony.

### 1.9 Rozszerzenia artykułów (z bloga)

Status: **wdrożone 2026-12-08** na gałęzi `feat/article-extras`
([projekt](../superpowers/specs/2026-12-08-article-extras-design.md)); zamiast listy słów
kluczowych bloga jest ramka CTA zarządzana w panelu. Przy migracji (faza 2): `series_slug` →
`article_series`, `series_part` → `articles.series_part`.

- Serie (`series_slug`, `series_part`, nawigacja serii), powiązane posty,
  nawigacja prev/next, TOC z nagłówków, reading time, CTA resolver
  (słowa kluczowe → CTA usługi). Wszystko jako prymitywy DS + pola w article.

### 1.10 Operacyjne (decyzje)

- **Sentry**: wdrożone 2026-12-09 (PR #189, #192). Opcjonalny `sentry/sentry-laravel`,
  wyłączony bez `SENTRY_LARAVEL_DSN`; bez PII, śladów wydajności, logów i breadcrumbs;
  `SentryEventScrubber` wysyła wzorzec trasy zamiast ścieżki i wycina wartości z
  komunikatów błędów bazy i HTTP. Szczegóły: dokument 10. Błędy JS (frontend) nie są
  podłączone — wymagają osobnej decyzji (zgoda cookie). Pulse/Nightwatch poza zakresem.
- **Response cache**: blog cache'uje pełne odpowiedzi gości; starter ma CSP
  z nonce — cache stron z nonce wymaga projektu (nonce nie może być cache'owany).
  Odłożone do osobnej decyzji architektonicznej.
- Analityka: zostaje Plausible (za zgodą cookie); własne śledzenie wizyt
  z bloga — do porzucenia lub późniejsza decyzja.

## Faza 2 — migracja bloga na starter (po fazie 1)

- **Treść tylko z bazy** (SQLite prod bloga → MySQL startera): eksport,
  transformacja, import. Bez migracji contentowych bloga.
- Mapa tabel (wstępna): `posts` (+per-język) → `articles`/`article_translations`
  (markdown!), `tags`/`post_tag` → tagi, `files` → `media_assets` (PDF
  cheat-sheet), `tips` → artykuły lub osobny zasób z generatora, `categories`
  → taksonomia do ustalenia, `comments` → moduł komentarzy,
  `newsletter_subscribers`/`newsletter_tags` → moduł newslettera, `contacts`
  → `contact_messages`, `users` (+role) → users + spatie roles, `settings`
  → `site_settings`, `post_visits`/`post_revisions` → zależnie od decyzji 1.6/1.10.
- **URL-e i redirecty:** blog ma tłumaczone slugi (`/oferta`, `/offer`,
  `/angebot`, `/tworzenie-stron-internetowych`…). Mapa starych URL-i → nowych
  (CMS catch-all + slug redirects startera); zachować 301 dla SEO.
- **i18n:** `lang/*.json` bloga (~2500 linii) → katalogi PHP startera
  (en/pl/de) z gate'em parytetu; `useTranslations()` → `useTranslation()`.
- **Design:** mapowanie wyglądu bloga na tokeny/prymitywy DS (bez surowego
  CSS — ADR-019). Motywy i efekty bloga przeniesione 2026-12-08 jako ADR-029.
- **Deploy:** przejście na Deployer 8 startera (artefakty, smoke, rollback);
  stary deploy.sh + PM2 bloga wycofane.
- Testy treści bloga (~33) przenoszone jako testy importu/danych, nie jako
  migracje.

## Poza zakresem / odłożone (świadome decyzje)

- Harmonogram motywów sezonowych i edytor motywów w panelu (same motywy i efekty
  przeniesiono 2026-12-08, ADR-029).
- PWA offline (vite-plugin-pwa/workbox, service worker, cache) — odłożone. Sama instalowalność (manifest + ikona aplikacji z panelu, bez service workera) jest w starterze od 2026-12-09.
- Socialite (Google/Facebook/GitHub) — kłóci się z Fortify+passkeys; odłożone.
- Cross-posting Medium/dev.to — odłożone.
- `barryvdh/laravel-translation-manager` — starter ma gate katalogów; odłożone.
- `spatie/laravel-medialibrary` — na blogu zainstalowany, nieużywany; nie przenosimy.
- `spatie/laravel-activitylog` — starter ma AuditLog; nie przenosimy.
- Ziggy — starter używa Wayfinder; nie przenosimy.

## Odroczone luki narzędziowe i CI (do rozważenia w przyszłości)

Stan na 2026-12-07. Zrealizowane od razu: job `workflows` w CI (actionlint
1.7.12 + zizmor 1.33.1, artefakty pinowane SHA-256; oba audyty czyste na
stanie bieżącym) oraz ręczny visualizer bundla (`npm run analyze` →
`bundle-stats.html` w korzeniu, dev-only, poza buildem produkcyjnym
i artefaktem).

Świadomie odroczone (decyzja właściciela 2026-12-07 — rozważyć później):

1. **Dependabot dla `composer` i `npm`** — obecnie tylko `github-actions`.
   Bez tego aktualizacje PHP/JS są w pełni ręczne (jak faza 0). Proponowane:
   weekly, grupowane minor/patch, target `develop`, cooldown jak przy actions.
2. **Nocny schedule CI** — brak triggera `schedule`; nocny job (audit + e2e
   + mysql/pgsql) łapie advisories i regresje między PR-ami.
3. **npm audit dla devDependencies** — job `audit` sprawdza tylko runtime
   (`--omit=dev`); łańcuch dev (pluginy vite itd.) poza audytem. Dependabot
   alerts pokrywa to częściowo; jawny job (nawet nieblokujący) domyka obraz.
4. Higiena: `laravel/chisel` w dependencies, ale nieużywany w kodzie aplikacji
   (spadek po upstreamie) — kandydat do usunięcia za zgodą.

Pozostałe rozważone i odrzucone jako overkill na obecnym etapie: Rector,
Infection (mutation testing), Enlightn/PHP Insights/Semgrep, visual regression
(Argos/reg-suit), Lighthouse CI (web-vitals już w e2e).

## Ryzyka i uwagi

- Konwersja markdown → format docelowy artykułów: największa niewiadoma
  (bloki kodu, surowy HTML w postach bloga). Spike pierwszy.
- `local` env: każdy zalogowany = admin; role testować na stagingu.
- `TODO.md` i `STATE.md` bywają nieaktualne — źródłem prawdy jest kod
  i docs/foundation.
- Budżety bundle (`bundle-budget.json`) — nie podnosić bez review; nowe
  prymitywy (markdown renderer, shiki) mogą wymagać lazy-loadingu i analizy
  budżetu (shiki jest ciężkie — rozważyć highlight.js lub lazy shiki).
- Każda zmiana auth/ról/migracji: bramka HIGH-RISK (jawna zgoda + review).
- Po composer changes: Boost regeneruje skille — przywracać hunty ADR-019.

## Szacunek (rząd wielkości)

- Faza 0: 1 dzień (aktualizacja + bramki).
- Faza 1: permissions 1–2 dni; markdown 2–3 dni (ze spike'em); komentarze
  2–3 dni (wątki + wzmianki); reakcje 1 dzień; newsletter 2–3 dni; rewizje
  1–2 dni; OG + rozszerzenia artykułów 2–3 dni. Razem ~2 tygodnie.
- Faza 2: ~1 tydzień (import danych, redirecty, i18n, design, deploy).