# Pokaz możliwości w demach i migracja bloga — plan

> **Dla wykonawców:** wymagany skill `superpowers:subagent-driven-development` albo
> `superpowers:executing-plans`. Kroki mają checkboxy. Plan jest szkicem do oceny; nie zatwierdza
> migracji, kluczy ani publikacji.

**Cel:** dema pokazują pełne możliwości aplikacji (mapa, panel, AI, API artykułów, realna analityka
i PageSpeed), a blog działa na aktualnym starterze jako pierwszy konsument i źródło realnych liczb.

**Architektura:** najpierw blog (`dominik-dev`) wraca na starter przez merge z `upstream`
(`Dommmin/starter`). Potem luki w demach domykamy w `starter-demos/demos/<zestaw>/` (dane, zdjęcia,
seedery), a w starterze tylko to, co jest wspólne (np. tryb pokazowy panelu). Zrzuty panelu powstają
z Playwrighta (`tests/e2e/demo-screens.spec.ts` już istnieje) i trafiają do galerii „Panel”.

**Stack:** Laravel 13, Inertia v3 + React, Pest, Playwright, Sanctum (moduł `article_api`),
`PageSpeedClient`, `SearchConsoleSetting`, `AiSetting`.

**Spec:** to jest spec i plan w jednym. Kontekst:
[doc 20](../../foundation/20-starter-modules-and-blog-migration.md),
[doc 22](../../foundation/22-industry-demos.md),
[plan układów dem](2026-12-17-demo-layouts-and-editor-plan.md).

## Stan zastany (sprawdzony 2026-12-17)

- **Mapa istnieje**, ale tylko w stopce: `MapEmbed` w
  [footer.tsx:223](../../../resources/js/design-system/primitives/footer.tsx), widoczna wyłącznie gdy
  `map_latitude` i `map_longitude` są ustawione (pola w `site-settings-form.tsx`). **Żaden seeder dema
  nie ustawia współrzędnych** (grep po `starter-demos/demos` i `database/seeders` pusty), więc mapy
  nie widać. To przyczyna, nie błąd komponentu. Strona Kontakt nie ma mapy w ogóle.
- **Analityka w starterze:** `PagespeedResult` + `CheckPageSpeedCommand` + `PageSpeedClient`,
  Search Console (`SearchConsoleSetting`, trasy `/search-stats/connection`), `BuildWeeklyReport`.
  Nie ma analityki ruchu (odsłony) — Search Console daje wyświetlenia/kliknięcia, nie odwiedziny.
- **API artykułów:** moduł `article_api` (domyślnie wyłączony), `POST /api/articles`, Sanctum
  `abilities:articles:write`, spec `docs/api/content-api.openapi.yaml`. W demo jest za
  `BlockChangesInDemo`.
- **AI:** `AiSetting` (klucz w panelu, wszyscy dostawcy), asystent admina. W demie `BlockChangesInDemo`
  blokuje zapisy, więc klucz i generowanie treści nie zadziałają.
- **Blog:** `dominik-dev`, gałąź `local/blog-develop` 4 commity za `origin/develop`,
  `STARTER_VERSION` 2026.10.21, remote `upstream` = starter (`no_push`). Starter jest wiele
  tygodni przed blogiem (moduły, motywy, SEO, powiadomienia, panel indigo, API artykułów).
- **Dema:** 5 zestawów (`forma`, `nordhaus`, `dentalis`, `lexora`, `lumiere`) w prywatnym
  `starter-demos`, `STARTER_REF` przypięty do starszego SHA niż bieżący starter.

## Globalne ograniczenia

- Migracje, sekrety (klucze AI/Google/PageSpeed), role i polityki: tylko po jawnej zgodzie na
  konkretny zakres (AGENTS.md). Plan oznacza takie kroki **[ZGODA]**.
- Brak commitów na `main`/`develop`, brak pushu i merge'u przez agenta. Commity: Conventional
  Commits po angielsku, ≤72 znaki.
- Dane dem fikcyjne; realne liczby tylko z bloga i tylko publiczne agregaty (bez PII).
- Żadnych kluczy w repozytoriach ani w `starter-demos`.
- Nowe prymitywy/warianty DS: najpierw propozycja i akceptacja (ADR-019).

## Przegląd ryzyk (Review Focus)

1. Mapa dema z współrzędnymi fikcyjnej firmy wskazuje prawdziwy adres osoby — używać punktów
   ogólnych (rynek/ratusz miasta), nie adresów prywatnych.
2. `MapEmbed` ładuje zewnętrzny iframe: CSP (`config/csp.php`) i zgoda cookies muszą go dopuszczać,
   inaczej mapa pusta w produkcji, mimo że działa lokalnie.
3. Publiczne demo z działającym kluczem AI = koszt i nadużycia. Wymagany limit, budżet i brak
   możliwości wpisania własnego klucza przez odwiedzającego.
4. Publiczne demo z działającym `POST /api/articles` = spam. Token tylko do odczytu/sandbox lub
   wideo/zrzuty zamiast żywego wywołania.
5. Migracja bloga: utrata slugów i przekierowań (`ArticleSlugRedirect`) = utrata SEO; ruch i indeksacja
   muszą być porównane przed i po przełączeniu domeny.

## Kolejność i bramki

Etap A (blog) blokuje etap D (realne liczby). Etapy B, C, E mogą iść równolegle po A0.
Każdy etap kończy się wynikiem do oceny przez człowieka.

---

## Etap A — migracja bloga na aktualny starter (najpierw)

### Task A0: Inwentaryzacja różnic blog ↔ starter

**Files:**
- Create: `docs/superpowers/plans/notes/2026-12-17-blog-diff.md` (w repo `dominik-dev`, robocza notatka)

- [ ] **Krok 1:** w `dominik-dev` `git fetch origin upstream`; zapisać `git rev-list --left-right --count
  HEAD...upstream/develop` i listę plików zmienionych tylko w blogu: `git diff --stat upstream/develop...HEAD`.
- [ ] **Krok 2:** sklasyfikować każdą lokalną zmianę bloga: (a) już jest w starterze (moduł
  komentarzy, reakcji, API artykułów, markdown) — porzucić; (b) specyficzna dla bloga (treść, motyw,
  deploy, domena) — zostaje; (c) brakuje w starterze — kandydat do PR-a do startera.
- [ ] **Krok 3:** zanotować decyzję dla każdej grupy; **otwarte pytania zgłosić człowiekowi**, nie zgadywać.

Wynik: tabela a/b/c. Bez zmian w kodzie.

### Wynik A0 (2026-12-17, tylko odczyt, bez zmian w `dominik-dev`)

Decyzja człowieka: **merge z `upstream`** (nie świeża instalacja).

- Wspólny przodek: `952f6207` (starter #229, panel indigo). Blog ma od niego **66 commitów**, starter
  `upstream/develop` (`342cbcd6`, #270) **104**. Starter: 294 pliki, +15,8 tys. linii.
- Blog-only (po odfiltrowaniu PDF-ów i importu): 229 plików, w tym 19 stron w `database/import/pages`
  oraz arkusze PDF w `public` — nie kolidują, zostają w blogu.
- **44 pliki zmienione po obu stronach = oczekiwane konflikty.** Grupy:
  1. **API artykułów** (`ArticleController`, `ArticleFilesRequest`, `routes/api.php`, `sanctum.php`,
     komendy tokenów, `ArticleApiTest`, `User.php`, `bootstrap/app.php`): ta sama funkcja zbudowana
     osobno (blog #21/#22, starter z modułem `article_api`). **Kandydat (a)** — bierzemy wersję
     startera, a z bloga przenosimy tylko to, czego brakuje (wejście z plików markdown, odrzucanie
     zagnieżdżonego YAML — poprawka z #22). Wymaga porównania kontraktów, żeby nie złamać skryptów bloga.
  2. **Hero z terminalem i sekcje strony głównej** (`terminal.tsx`, `Home*Data`, `BuildHomeSections`,
     `section-form*`, `HomeSectionContentRules`, `hero.tsx`, `heading.tsx`, `welcome.sections.test.tsx`):
     rozwój bloga, który starter rozwijał równolegle (sekcje, motywy). **Kandydat (c)** — rozstrzygnąć,
     czy terminal ma trafić do startera jako wariant DS (wymaga akceptacji właściciela DS), czy zostaje
     lokalnym wyjątkiem bloga.
  3. **Nawigacja i chrome** (`PublicNavigation`, `MenuItemType`, `public-header/chrome`, `navigation/form.tsx`):
     starter ma niezatwierdzone lokalne zmiany w tych samych plikach — **przed merge'em ustalić ich
     status**, bo wejdą do `upstream` dopiero po scaleniu.
  4. **Tłumaczenia** (`lang/{pl,en,de}/{admin,public,validation}.php`), `composer.*`, `.env.example`,
     `ci.yml`, `app.css`, `generated.d.ts`: mechaniczne; `generated.d.ts` i `composer.lock`
     regenerować, nie scalać ręcznie.
- **Decyzja (2026-12-17): hero z terminalem zostaje tylko w blogu** — bez PR-a do startera i bez nowego wariantu DS. W A2 przy konfliktach grupy 2 przenosimy `terminal.tsx` i jego użycie jako lokalne rozszerzenie bloga, a resztę bierzemy ze startera.
- **Blog-only i zostaje:** `ImportBlogCommand`, `SetupBlogSiteCommand`, `live-posts.json`, treści,
  `ArticleDownloadData`, `TagRepository`, `articles/index.tsx` i `show.tsx` (do sprawdzenia przy A2,
  czy starter nie ma nowszych odpowiedników po zmianie markdownu).
- Kolejność: pull wolnych od konfliktu grup nie istnieje, więc **jeden merge, konflikty grupami 4 → 3 → 1 → 2**.
- Uwaga: lokalny `develop` startera ma niezatwierdzone zmiany (nawigacja, admin shell, `ArticleShowcaseSeeder`).
  Merge z `upstream/develop` ich nie zawiera; jeśli mają trafić do bloga, najpierw muszą wejść do startera.

### Wynik A2 — stan 2026-12-17 (merge rozpoczęty, niezatwierdzony, niezweryfikowany)

Decyzje: blog **bez** lokalnych zmian nawigacji startera (dociągnięte później).
Worktree: `dominik-dev-worktrees/sync-2026-12`, gałąź `chore/sync-starter-2026-12`, merge z
`upstream/develop` (`342cbcd6`) w toku — 27 konfliktów rozwiązane i dodane do indeksu, **bez commita**.

- API artykułów: wzięta wersja startera. **Zmiana kontraktu:** trasy to teraz `/api/v1/articles`
  (blog miał `/api/articles`), wymagany `MODULE_ARTICLE_API=true`. Skrypty/klienci publikujący na
  blogu muszą dostać nowy adres przed wdrożeniem. Lista `GET /tags|series|articles` jest nowa.
- Hero: `terminal` zachowany jako rozszerzenie bloga w `components/home/hero-section.tsx`
  (obok nowego `variant` ze startera); Pest i test frontendu terminala przeniesione.
- Teksty „Projekty/Projects” bloga zachowane, dołożone klucze usług ze startera.
- Nawigacja: `public-header` wg startera (`showLoginLink`), gałąź blogowa `registerUrl` zastąpiona.
- **Weryfikacja (2026-12-17): `make check` w worktree bloga PASS** — frontend 122 pliki / 738 testów,
bramka i18n 23, Pest 2328 testów / 34424 asercji, PHPStan 0 błędów, `tsc` czysty. Poprawki wynikłe z merge'a:
- usunięta starterowa `2026_12_16_200000_create_personal_access_tokens_table.php` (duplikat blogowej
  `2026_12_14_194550_…`, ten sam schemat; **za zgodą 2026-12-17**; prod ma już tę tabelę z blogowej);
- zdublowany alias `abilities` w `bootstrap/app.php`;
- `terminal` dodany do podglądu hero w panelu i fixtur testów; etykieta terminala przez prop `terminalLabel`
  (zakres katalogu i18n: hero-section renderuje się też w panelu).
Stos lokalny: projekt Compose `blog-sync-2026-12`, port 8082, `compose.override.yaml` z podsiecią
`10.231.90.0/24` (pula sieci Dockera pełna) — **nie commitować tego pliku**.

Do sprawdzenia po uruchomieniu kontroli: `generated.d.ts` (regenerować), `composer.lock` (nie
  scalany ręcznie), testy `ArticleApiTest` startera na danych bloga, E2E artykułów.

### Task A1: Kopia bezpieczeństwa i baza odniesienia **[ZGODA: dostęp do prod]**

- [ ] **Krok 1:** potwierdzić z człowiekiem, że backup produkcyjnej bazy bloga (`ssh blog`) jest
  świeży i przywracalny (reguła release.md: restore, nie tylko dump). Agent nie dotyka prod.
- [ ] **Krok 2:** zapisać liczby odniesienia: liczba artykułów, slugów, przekierowań, adresów w sitemapie
  (z lokalnej kopii, nie z prod).

### Task A2: Merge startera do bloga

**Files:** Modify: wg A0, głównie `composer.*`, `package*.json`, `database/migrations`, `resources/js`.

- [ ] **Krok 1:** w osobnym worktree z gałęzi `origin/develop` bloga utworzyć `feat/sync-starter-2026-12`.
- [ ] **Krok 2:** `git merge upstream/develop`; konflikty rozwiązywać na korzyść startera dla kodu wspólnego
  i bloga dla treści/konfiguracji (`.env.example`, motyw, deploy). Nie zmieniać migracji już uruchomionych na prod.
- [ ] **Krok 3:** zaktualizować `STARTER_VERSION` na SHA startera.
- [ ] **Krok 4:** `make check` i `make test` w blogu. Oczekiwane: zielone; czerwone → przyczyna
  `plik:linia` przed poprawką (AGENTS.md).
- [ ] **Krok 5:** commit `chore(merge): sync starter develop`.

### Wynik A3 — propozycja migracji do zgody (2026-12-17, tylko odczyt kodu)

Porównanie `origin/develop` bloga z merge'em `a8277ae6`: **4 nowe migracje**, 0 zmienionych, 1 usunięta
(duplikat tokenów, patrz wyżej). Wszystkie addytywne (expand-only), każda ma `down()`.

| Migracja | Zmiana | Dane istniejące | Odwracalność |
| --- | --- | --- | --- |
| `2026_12_15_161540_add_body_and_optional_story_to_projects` | `projects`, `project_translations`: kolumna `body` (json, null) + `problem/solution/outcome` → nullable (`change()`) | bez utraty; blog ma projekty, wartości zostają | `down()` uzupełnia NULL pustym tekstem, potem przywraca NOT NULL i usuwa `body` — traci treść `body` |
| `2026_12_15_233225_add_show_login_link_to_site_settings_table` | `site_settings.show_login_link` bool, domyślnie `true` | domyślnie zachowuje obecny wygląd (link logowania widoczny) | `dropColumn` |
| `2026_12_16_100000_add_body_to_services` | `services`, `service_translations`: `body` json null | tabele usług bez zmian danych | `dropColumn` |
| `2026_12_16_120000_create_sms_settings_table` | nowa tabela `sms_settings` (singleton, token szyfrowany `APP_KEY`, FK `updated_by` → `users`) | brak; tabela pusta | `dropIfExists` |

Uwagi dla decyzji:
- Zmiana `change()` kolumn tekstowych na nullable wykonuje `ALTER`; na MySQL może blokować `projects` na
  krótko, tabele są małe. `change()` działa natywnie w Laravel 13, bez DBAL.
- Nie wiem, które z tych migracji prod już ma: stan `migrations` na produkcji sprawdza człowiek
  (`php artisan migrate:status` przez `ssh blog`, tylko odczyt) — agent nie dotyka prod.
- Gdyby prod miał dodatkowe migracje spoza `origin/develop`, wynik tego porównania jest niepełny.
- Zgoda wymagana na: uruchomienie czterech migracji **na kopii** bazy bloga (krok 2 A3), a osobno na
  produkcji w trakcie wdrożenia (A5, wykonuje człowiek po backupie z dowodem restore).
- Po migracjach test integralności: liczba artykułów, projektów, tłumaczeń i przekierowań
  musi zgadzać się z liczbami odniesienia z A1.

### KOREKTA założeń A1/A3/A5 (2026-12-17, po odczycie `ssh blog`)

**Produkcja `blog` (vps-37630070) to stary, odrębny blog**, nie `dominik-dev`: SQLite, 84 migracje, wydanie
2026-12-11, tabele `posts`, `categories`, `tips`, `post_visits`, Pulse. Wspólne z kodem `dominik-dev` są
tylko **3 migracje**. Wniosek: czterech nowych migracji nie uruchamia się na produkcji — **nie ma tam bazy
nowego schematu**. „Migracja bloga” to wdrożenie nowego systemu z własną bazą i import treści ze starej
(`ImportBlogCommand`, `live-posts.json`), a nie `migrate` na starej bazie. A1 (backup) dotyczy więc starej
bazy jako źródła treści; A5 to pierwsze wdrożenie nowej aplikacji, nie aktualizacja.

Co wykonano zamiast: kopia lokalnej bazy `dominik-dev-local` (MySQL, 153 artykuły / 306 tłumaczeń —
zgodne z 306 postami starego bloga) w osobnym wolumenie `blog-sync-2026-12_mysql`, na niej `migrate`:
4 nowe migracje + blogowa `personal_access_tokens` **DONE**, 0 pending. Liczby przed/po **identyczne**
(artykuły 153, tłumaczenia 306, projekty 9 + 18, strony 13, tagi 34, użytkownicy 1). `show_login_link` = 1.

**Skutek dla etapu D:** stary blog ma **72 321 odsłon** w `post_visits` (2025-08-07 → 2026-12-17; kolumny
`post_id`, `visited_at`, `ip_address`). To realne odsłony do pokazu — odpowiedź na pytanie 3: nie trzeba
nowego narzędzia, żeby pokazać historię. Do eksportu tylko agregaty (odsłony na dzień/post); `ip_address`
to dane osobowe i nie opuszcza kopii. Nowa aplikacja nie ma odpowiednika `post_visits` — jeśli odsłony mają
być liczone dalej, to osobna decyzja (nowa tabela = migracja za zgodą).

Kopia starej bazy: scratchpad sesji (`…/scratchpad/prod-blog/blog-prod.sqlite`, chmod 600, poza repo,
zawiera dane osobowe: 3 użytkowników, 2 subskrybentów, 1 komentarz, adresy IP odsłon).

### Wynik porównania treści: stary blog ↔ nowy (2026-12-17, odczyt)

Stara baza (`ssh blog`, kopia 2026-12-17) vs lokalna baza nowego bloga (stan sprzed dzisiejszych zmian):

- **Zakres identyczny:** 306 = 306 tłumaczeń, pary (język, slug) zgodne 1:1, 0 brakujących, 0 nadmiarowych.
  Status wszystkich w nowej: `published` (164 z datą w przyszłości = zaplanowane).
- **Daty — wniosek do rozstrzygnięcia:** stary blog liczy w `Europe/Warsaw`, nowy w `UTC`.
  142 opublikowane różnią się **dokładnie o offset Warszawy** (poprawna konwersja). 164 zaplanowane mają
  **identyczny zapis** w obu bazach, więc zakładając, że stara baza trzyma czas lokalny, w nowej
  ukażą się **1–2 h później** niż w starej. Do sprawdzenia przed publikacją (np. 2026-12-18 08:00 starej =
  07:00 UTC). Naprawa to korekta dat zaplanowanych w imporcie, nie migracja schematu.
- **Tytuły:** 4 różne (2 posty × PL/EN: „PHP PATCH false/0/brak pola”, „strefy czasowe DST”) — zmiany
  redakcyjne, do potwierdzenia, która wersja jest właściwa.
- **Treść:** 198 z 306 różni się. Żadna różnica nie jest samymi białymi znakami.
  25 = tylko dopisany link do PDF (ściąga), reszta (173) = m.in. dopisane linki PDF, usunięty duplikat
  nagłówka H1, przepisane odnośniki `/blog/…` → `/articles/…`, i **zmiany merytoryczne starego bloga
  po imporcie** (stary dostawał kolejne migracje „fix/publish wave” do 2027-08-17). 152 z różnic dotyczy
  zaplanowanych. Wniosek: lokalna baza nowego bloga jest **starsza niż produkcja** → przed wdrożeniem
  trzeba **ponownie zaimportować treść ze świeżej bazy starego bloga** (nie z lokalnej kopii).
- **Przekierowania:** `ImportBlogCommand` buduje `/blog/{slug}` → `/articles/{slug}` oraz
  `/blog/tag/{slug}` → `/articles?tag=…` — test pokrycia wszystkich 306 adresów w A4.

### DECYZJA (2026-12-17): źródłem treści jest produkcyjna baza starego bloga

Właściciel: baza ze `ssh blog` jest aktualna i to ją dostosowujemy do nowego schematu, a potem wdrażamy
razem z całą aplikacją. **Lokalna baza `dominik-dev-local` nie jest źródłem** (starsza o zmiany po imporcie:
198 różnic treści, 152 w zaplanowanych). Zmiana planu:

- **A3′ — konwerter SQLite → nowy schemat** (zamiast `migrate` na starej bazie): nowa komenda
  `blog:import-legacy {sqlite}` w `dominik-dev`, idempotentna, uruchamiana na świeżej bazie nowego schematu.
  Mapowanie: `posts` → `articles` + `article_translations` (para PL/EN po `translation_key`), `tags`/`post_tag`
  → `tags`, `series_slug/series_part` → `article_series`, `files` (PDF) → media, `comments` → `comments`,
  `newsletter_subscribers` → `newsletter_subscribers`, `/blog/…` → przekierowania. Daty: z `Europe/Warsaw`
  na UTC (dla wszystkich 306, także zaplanowanych — to rozwiązuje wątek 1–2 h). Test na syntetycznym
  SQLite o schemacie starego bloga (bez danych prod w repo).
- **Dane osobowe — wymagają osobnej zgody zakresu:** `users` (3), `newsletter_subscribers` (2), `comments` (1),
  `post_visits.ip_address` (72 321 wierszy). Domyślnie: posty, tagi, serie, media, przekierowania — tak;
  osoby i IP — dopiero po zgodzie; odsłony — tylko jako agregaty dzienne.
- **Docelowy silnik bazy** produkcji nowego bloga: do potwierdzenia (MySQL wg `.env.example`).
- **Wdrożenie** (baza + aplikacja razem) wykonuje człowiek (release.md); agent przygotowuje paczkę,
  manifest, komendę importu i checklistę oraz test liczb 306/306 po imporcie.

### DECYZJA (2026-12-17, 2): wszystko ze starej bazy zostaje; produkcja nowego bloga = SQLite

Zakres importu: **wszystkie dane osobowe** (użytkownicy, subskrybenci, komentarz, IP odsłon, zgody cookies).
Silnik: **SQLite** (jak stary blog; `config/database.php` ma domyślnie `sqlite`).

Mapowanie stara → nowa baza i **luki schematu** (każda luka = migracja, wymaga zgody na konkretny zakres):

| Stara tabela (wiersze) | Nowa tabela | Luka |
| --- | --- | --- |
| `posts` (306), `post_tag` (980), `tags` (37), `series_*` | `articles`, `article_translations`, `article_tag`, `tags`, `article_series` | brak |
| `post_revisions` (658) | `content_revisions` (`snapshot` json) | brak |
| `files` (144, PDF) | `media_assets` | pliki fizyczne kopiuje człowiek razem z `storage` |
| `comments` (1) | `comments` | brak (`user_id`, `body`, `status`) |
| `users` (3) | `users` + `model_has_roles` | hasła (bcrypt) przenoszone bez zmian; **tokeny OAuth** (google/facebook/github) — nowa aplikacja ich nie obsługuje |
| `newsletter_subscribers` (2) | `newsletter_subscribers` | **brak kolumn** `token`, `ip_address`, `mailerlite_id` (`gdpr_consent` → `consented_at`) |
| `post_visits` (72 321, IP) | — | **brak tabeli** `article_visits` |
| `cookie_consents` (925, IP, user agent) | — | **brak tabeli** dowodów zgód |
| `settings` (21) | `site_settings` | ręczne mapowanie pól |
| `contacts`, `tips`, `announcements`, `categories` | — | puste (0 wierszy), nic do przeniesienia |

**Propozycja migracji do zgody (expand-only, nullable, bez zmian istniejących danych):**
1. `newsletter_subscribers`: `+ token string(64) null unique`, `+ ip_address string(45) null`, `+ mailerlite_id string null`.
2. `article_visits`: `id`, `article_id` (FK → `articles`, `nullOnDelete`), `user_id` (null, FK → `users`, `nullOnDelete`),
   `ip_address string(45) null`, `visited_at timestamp` + indeks `(article_id, visited_at)`.
3. `cookie_consents`: `id`, `user_id` null, `ip_address string(45) null`, `consent_type`, `analytics bool`,
   `marketing bool`, `user_agent text null`, `created_at`.
Odsłony i zgody przenosimy 1:1 (z IP) — decyzja właściciela. Nowy rejestrator odsłon (middleware zapisujący
`article_visits`) to osobny zakres, o który zapytam po imporcie, jeśli licznik ma działać dalej.

**Ryzyka SQLite na produkcji (do potwierdzenia):** jeden zapis naraz — kolejki, sesje i cache nie mogą
dzielić pliku z zapisami treści pod obciążeniem (kolejka/cache/sesje: Redis lub osobny plik SQLite),
tryb WAL, backup przez `sqlite3 .backup` (nie kopia otwartego pliku), test `migrate` na SQLite
(Pest już biegnie na SQLite — kompatybilność migracji `change()` potwierdzona).
**Do rozstrzygnięcia:** tokeny OAuth użytkowników (porzucić czy zachować w osobnej kolumnie szyfrowanej).

### Wynik próby importu na spójnej migawce (2026-12-17)

- Migawka: `VACUUM INTO` na serwerze (brak `sqlite3`), `integrity_check` ok, plik tymczasowy usunięty z serwera.
  Wcześniejsza kopia `scp` była uszkodzona i **nie** nadaje się jako źródło ani backup.
- Produkcja ma **350 postów** (175 PL + 175 EN; 204 zaplanowane do 2027-12-20), nie 306.
- `blog:import-legacy` na świeżej bazie: kod 0; tłumaczenia 350 (=350), artykuły 175, odsłony 72 410 (=72 410),
  zgody 925 (=925), konta 3+admin, komentarz 1, subskrybenci 2, przekierowania 569.
- `cheatsheets.json` pokrywał tylko stare wpisy; brakujące 44 wpisy (22 PDF-y) uzupełnione, patrz „Stan wdrożenia importera” niżej.

### Wynik testu przekierowań (2026-12-18)

Test na świeżej bazie po `blog:setup-site` i `blog:import-legacy` z migawki produkcyjnej, z `APP_PUBLIC_DEFAULT=pl` i `APP_PUBLIC_LOCALES=pl,en` (jak w `.env.example`). Bez tych zmiennych `/en/...` jest obcinane do wersji bez prefiksu, więc muszą być na serwerze.

- **Posty:** 350 z 350 starych adresów `/blog/{slug}` i `/en/blog/{slug}` zwraca 301 na właściwe `/articles/...`. Cele: 146 daje 200, 204 daje 404. To dokładnie 204 posty z datą w przyszłości, więc ukryte do dnia publikacji.
- **PDF-y:** 187 z 188 starych `/storage/files/<uuid>.pdf` przechodzi 301 na istniejący plik. Wyjątek: jeden uuid jest wspólny dla PL i EN (docker-cheat-sheet), przekierowanie idzie do wersji PL.
- **Mapa strony:** wszystkie 214 adresów z `database/import/sitemap.txt` kończy na 200 po przekierowaniach.
- **Luki:** tagi `composer`, `doctrine`, `validation` nie mają postów, więc nie powstały i ich 6 adresów (`/blog/tag/{x}`, `/en/blog/tag/{x}`) daje 404. Stare `/about` i `/categories` (stare `permanentRedirect`) dają 404. `/de` i `/de/...` dają 404, bo publiczne są tylko pl i en.

### Stan wdrożenia importera i merge'u (2026-12-20)

Worktree bloga `dominik-dev-worktrees/sync-2026-12`, gałąź `feat/legacy-import`, **niewypchnięta**. Commity (od najstarszego):

| SHA | Zakres |
| --- | --- |
| `2b85a05a` | `blog:import-legacy` plus 3 migracje (subskrybenci, `article_visits`, `cookie_consents`) |
| `c1095dc0` | 44 wpisy i 22 PDF-y ściąg (7,8 MB); `cheatsheets.json` ma 188 wpisów |
| `44cc438d` | przekierowania: puste tagi, `/about`, `/categories` |
| `8768ab3d` | odsłony importowane przyrostowo (zgody cookies nadal jednorazowo) |
| `33d96530` | merge `upstream/develop` (122 commity startera, bez konfliktów; logowanie social, asystent, lead magnety, 11 migracji) |
| `b7a76dba` | czas odsłony z `created_at` (stary `visited_at` w większości już w UTC, `created_at` w czasie warszawskim) |
| `eb3ef5e5` | merge `upstream/develop` (2026-12-21; 11 commitów ops z #288–#290, bez konfliktów, `make check` zielony: 2852 testy Pest) |

**Migracja ops z `eb3ef5e5` nie była jeszcze próbowana na kopii bazy:** `2026_12_19_191654_add_ops_recipient_columns_to_site_settings` dodaje `ops_alert_emails` i `ops_report_emails` (`string(500)`, `nullable`), `down()` je usuwa.
Przed wdrożeniem trzeba ją przepuścić na świeżej migawce (wymaga zgody).

**Próba na kopii bazy (lokalnie, SQLite z migawki):** 99 migracji wykonanych, 0 oczekujących, `integrity_check` ok, 0 naruszeń kluczy obcych.
Liczby równe źródłu: 350 tłumaczeń (175 artykułów), 72 410 odsłon, 925 zgód, 1 komentarz, 2 subskrybentów, 3 konta; `social_identities` istnieje i jest pusta
(stara baza nie ma danych OAuth, tylko puste kolumny w `users`). Cofanie migracji (`down()`) nie było wykonywane.
Ograniczenie: ok. 20 odsłon z nocy zmiany czasu (2025-10-26, 2026-10-25) może mieć godzinę przesunięcia (0,03%, liczby bez zmian).

**Przegląd w przeglądarce po merge'u:** strona główna, lista artykułów, artykuł z PDF-em, wersja EN (hreflang i canonical poprawne), logowanie, dashboard i lista artykułów
w panelu działają; 101 zaplanowanych artykułów, najbliższy 2026-12-23 08:00. Nie oglądane: jasny motyw i mobile po merge'u, wyszukiwarka, newsletter,
komentarze, seria, asystent, pozostałe ekrany panelu.

**Warunki wdrożenia wykryte w próbach:**
- `.env`: `APP_PUBLIC_DEFAULT=pl`, `APP_PUBLIC_LOCALES=pl,en`.
- Kolejność: `migrate`, `blog:setup-site`, `blog:import-legacy`; bez `blog:setup-site` nie ma stron stałych.
- Wdrożenie musi wykonać `storage:link` (bez `public/storage` nie ładują się okładki artykułów); nie sprawdzono, czy recepta Deployera to robi.
- Sesje, kolejki i cache na SQLite: osobne pliki albo Redis (próbne `array` psuje logowanie); tryb WAL; backup przez `VACUUM INTO` lub `.backup`.
- Konto administratora musi mieć zweryfikowany e-mail; stare konta z bazy importu są już zweryfikowane lub dostają link resetu (do potwierdzenia na produkcji).

**Migawka produkcyjna skasowana** (2026-12-20), z serwera usunięty plik tymczasowy. Nowa próba wymaga świeżej migawki i zgody.

**Zostaje przed wdrożeniem:** ponowny `merge upstream/develop`, gdyby starter ruszył dalej od `cf233fc8`; SQLite na produkcji (jak wyżej);
skrypty publikujące na `/api/v1/articles` z `MODULE_ARTICLE_API=true`; aplikacje OAuth u Google i GitHuba, sekrety i `MODULE_SOCIAL_LOGIN=true` (człowiek);
paczka, manifest i checklista wdrożenia (A5, człowiek wdraża); push i PR gałęzi `feat/legacy-import` (człowiek).

### Task A3: Nowe migracje startera na kopii danych **[ZGODA]**

- [ ] **Krok 1:** przygotować listę migracji nowych względem prod bloga (`make artisan ARGS='migrate:status'`
  na kopii) i przedstawić człowiekowi z oceną odwracalności.
- [ ] **Krok 2:** po zgodzie uruchomić je na kopii bazy bloga; sprawdzić integralność artykułów,
  tłumaczeń, tagów, przekierowań (liczby z A1 muszą się zgadzać).

### Task A4: Włączenie modułów i konfiguracja bloga

- [ ] **Krok 1:** w `.env` bloga: `MODULE_COMMENTS`, `MODULE_REACTIONS`, `MODULE_NEWSLETTER`,
  `MODULE_ARTICLE_API` wg decyzji (A0). Sekrety wpisuje człowiek.
- [ ] **Krok 2:** Pest: test, że slugi i przekierowania z A1 odpowiadają 301/200 (`tests/Feature/Content/BlogMigrationRedirectsTest.php`,
  dane syntetyczne, bez treści prod).
- [ ] **Krok 3:** zrzuty E2E najważniejszych stron (lista, artykuł, kontakt) do porównania wizualnego.

### Task A5: Wdrożenie i przełączenie **[wykonuje człowiek]**

- [ ] Agent przygotowuje manifest, checklistę i listę ręcznych smoke testów; człowiek deployuje
  (release.md). Po wdrożeniu: Search Console i PageSpeed bloga mierzone od dnia zero (podstawa etapu D).

---

## Etap B — mapa i widoczność funkcji w demach

### Task B1: Mapa w każdym demie

**Files:**
- Modify: `starter-demos/demos/<zestaw>/database/seeders/Demo/*` (ustawienie `map_latitude`, `map_longitude`, `map_url`)
- Modify: `starter/config/csp.php` (jeśli iframe mapy blokowany — sprawdzić najpierw w przeglądarce)
- Test: `tests/e2e/demo-set.spec.ts` (asercja widoczności mapy per zestaw)

- [ ] **Krok 1:** w przeglądarce potwierdzić przyczynę (brak współrzędnych) i sprawdzić konsolę pod kątem CSP.
- [ ] **Krok 2:** test E2E: dla każdego zestawu na `/kontakt` i w stopce widoczny `MapEmbed` z dostępną nazwą; czerwony.
- [ ] **Krok 3:** dopisać współrzędne ogólnych punktów miasta (ryzyko 1) w seederach pięciu zestawów.
- [ ] **Krok 4:** jeśli kontakt nie ma mapy — **zaproponować** (nie implementować) sekcję mapy na stronie Kontakt;
  wymaga akceptacji DS.
- [ ] **Krok 5:** zielony E2E; commit w `starter-demos`: `feat(demos): set map coordinates in every demo`.

### Task B2: Spis funkcji niewidocznych w demach

**Files:** Create: `starter-demos/docs/feature-coverage.md`

- [ ] **Krok 1:** zbudować macierz funkcja × demo (✓/✗): mapa, FAQ, komentarze, reakcje, newsletter,
  wyszukiwarka, motywy, język EN/DE, rezerwacje (`config/booking.php`), formularze kontaktowe z polami,
  push/SMS, Turnstile, wersje robocze i podgląd (`ContentPreviewLink`), redirecty, audyt, zapisane widoki.
- [ ] **Krok 2:** dla każdej luki zdecydować: włączyć w demie / pokazać tylko na zrzucie / świadomie pominąć.
  Rekomendacja: włączyć FAQ, wyszukiwarkę, newsletter, komentarze+reakcje na przykładowym wpisie,
  rezerwacje tam, gdzie branża pasuje (dentalis, lumiere, forma).
- [ ] **Krok 3:** zatwierdzenie listy przez człowieka przed Taskiem B3. Zakres dokładamy bez nowych
  migracji; wszystkie wymienione moduły już mają tabele.

### Task B3: Włączenie wybranych modułów w demach

- [ ] Per demo: `MODULE_*` w konfiguracji dema + dane w seederze + asercja E2E widoczności. Jeden commit na demo.

### Wynik etapu B (2026-12-21) — kod gotowy, nic nie wypchnięte

Repozytorium `starter-demos`, wszystkie gałęzie lokalne od `origin/main` (`4d6a608`):

- **`feat/demo-map-coordinates`** (4 commity): `57a9478` współrzędne środka miasta we wszystkich pięciu
  zestawach (forma Kraków, nordhaus Kartuzy, dentalis Płock, lexora Łódź, lumiere Poznań) z testem w każdym
  `<Zestaw>SetTest`; `01a65d1` FAQ (5 PL + 5 EN) i akcja „Umów rozmowę” w forma; `c4c6b13` ta sama akcja
  w nordhaus; `d103f54` poprawka kontrastu mapy w stopce lumiere (przycisk mapy miał jasny tekst na jasnym
  tle, 1,03:1 i 3,79:1) z testem WCAG ≥ 4,5 w obu motywach.
- **`docs/demo-feature-coverage`** (2 commity `b0cf9dc`, `f00cde4`): `docs/feature-coverage.md` — macierz
  funkcja × demo i sekcja „Decyzje i stan”. Rezerwacje oznaczone `*BOOKING_URL`: `/book-appointment` i akcja
  `HomeLinkTarget::Booking` istnieją tylko przy poprawnym `BOOKING_URL`.
- Obejrzane w przeglądarce wszystkie pięć dem: mapa i współrzędne OSM w stopkach, brak błędów w konsoli,
  brak poziomego przewijania (także 375 px).
- Testy: 159 Pest (`Demo|ThemeContrast|ThemeRegistry`) zielone, `check:ui-contract` PASS. Nie uruchomione:
  pełne `make check` i `make e2e` na demach; wizualna kontrola mapy lumiere po poprawce; `/book-appointment`
  (adres zastępczy).
- Zestawy nie wołają `ArticleSeeder`/`CommentSeeder`: brak bloga, komentarzy, reakcji i szkiców, więc
  komentarze i reakcje wymagają decyzji o 1–2 wpisach w zestawach.
- Żywe dema potrzebują **resetu** (nie samego seedu), by dostać współrzędne i FAQ.

---

## Etap C — pokaz panelu administracyjnego

### Task C1: Zrzuty panelu per demo

**Files:**
- Use: `tests/e2e/demo-screens.spec.ts`, `demo-journeys.ts`
- Create: `starter-demos/docs/panel-gallery/<zestaw>/*.png` (poza głównym repo startera)

- [ ] **Krok 1:** zdefiniować listę ekranów (Pulpit, Edytor strony z wyborem układu, Sekcje, Media,
  Ustawienia witryny z mapą, Motywy, SEO i podglądy, Wyniki wyszukiwania, Powiadomienia, Użytkownicy i role).
- [ ] **Krok 2:** rozszerzyć spec o ścieżkę „zrzuty panelu” uruchamianą osobnym tagiem (nie w domyślnym `make e2e`).
- [ ] **Krok 3:** wygenerować zrzuty w jasnym i ciemnym motywie, 1440 i 390 px; PII zastąpione danymi fikcyjnymi.
- [ ] **Krok 4:** commit w `starter-demos`: `docs(demos): add panel screenshot gallery`.

### Wynik C1 (2026-12-21) — zrzuty wygenerowane i zatwierdzone, nic nie wypchnięte

- **Startera** (`feat/demo-panel-gallery`, `ea02b55b`, 4 pliki): `tests/e2e/demo-panel.spec.ts` (tylko przy
  `E2E_DEMO_SET`; 13 ekranów × jasny/ciemny × 1440/390 px = 52 PNG na zestaw, świeża strona na ekran),
  opcja `app:e2e-prepare --accounts-only` (konta admin/editor bez kasowania treści dema, z testem),
  `Makefile` (`E2E_SEED` woła `--accounts-only`, `E2E_SPECS` obejmuje nowy spec).
- **starter-demos** (`docs/panel-gallery`, `fd620c9`, 261 plików ≈ 29 MB): `docs/panel-gallery/<demo>/
  <jasny|ciemny>-<1440px|390px>/<ekran>.png` dla pięciu zestawów + `README.md` z poleceniem regeneracji.
  Przebiegi: 5 × „4 passed”. Obejrzane próbki: forma, nordhaus, dentalis; pozostałych nie oglądano.
- **Znane wady zrzutów:** pulpit pokazuje ostrzeżenia środowiska e2e (debug, brak 2FA) i zera statystyk;
  konto „E2E Admin” widoczne; menu boczne kończy się na 900 px; przyklejony pasek „Save settings” nakłada się.
- **Kolejność:** PR startera musi wejść przed ponowną regeneracją zrzutów.
- **Odroczone do decyzji:** wygląd pulpitu w publicznej galerii (poprawić środowisko albo pominąć ekran),
  wpisy w zestawach, `BOOKING_URL` (konto Cal.com/Calendly po stronie człowieka), mapa na stronie Kontakt
  (propozycja DS). Do wypchnięcia i PR: cztery gałęzie (dwie z etapu B, galeria, spec startera).

### Task C2: Publiczna prezentacja panelu (wynik 2026-12-22)

- [x] Decyzja (2026-12-22): **(a) galeria jako podstrona w blogu** (`dominik-dev`), (c) nagranie później,
  (b) żywy panel w trybie `APP_DEMO` bez zmian w kodzie: `BlockChangesInDemo` blokuje zapis, a
  `DemoLoginController` loguje jako przykładowego administratora (link da się wyłączyć w panelu, D6).
  Pokazywany tylko na rozmowie z klientem, nigdy publicznie (README: `APP_DEMO` loguje każdego jako admina).
- [x] Zestaw do wklejenia w panelu bloga (bez zmian w kodzie i bazie bloga): `starter-demos`, gałąź
  `docs/panel-gallery`, commit `55dfde4` — `docs/panel-gallery/web-forma/` (8 ekranów × jasny/ciemny,
  1440 px, WebP, 840 KB) i `strona-panel.md` z treścią; pełne zrzuty `forma-pl-screen/` (52 PNG).
- Zmiany względem pierwszej wersji galerii: polski interfejs, konto „Administrator” zamiast „E2E Admin”,
  ujęcia na wysokość ekranu (bez artefaktów zrzutu całej strony), ekrany „Usługi” i „Realizacje” zamiast
  „Użytkownicy” i „Audyt” (konta e2e i szum wpisów), pulpit pominięty (ostrzeżenia środowiska).
- Starter: `feat/demo-panel-gallery`, commit `d2a9370e` — `app:e2e-prepare --admin-name/--admin-locale`
  (z testem, 14 zielonych), tryb `E2E_PANEL_VIEWPORT=1`, locatory PL/EN, `E2E_ADMIN_ARGS` w Makefile.
  Nie uruchomione: pełne `make check` i `make e2e`.
- **Zostaje:** wklejenie strony w panelu bloga (człowiek), oglądnięcie pozostałych 14 obrazów, zestawy
  pozostałych czterech dem w tym trybie, ujęcie 390 px, nagranie (c). Menu boczne w zrzutach pokazuje
  pozycje bloga (Artykuły, Serie), bo zestawy nie mają wpisów.

---

## Etap D — AI, API artykułów, analityka i PageSpeed

### Task D1: AI w demie bez ryzyka kosztów **[ZGODA: klucz]**

- [ ] **Krok 1:** zbadać, co dziś robi `BlockChangesInDemo` wobec tras `ai_settings` i asystenta
  (test Pest odmowy: brak mutacji i brak wywołania dostawcy — `tests/Feature/Demo/DemoAiBlockedTest.php`).
- [ ] **Krok 2:** zaproponować wariant: (A) nagrane odpowiedzi asystenta w demie (zero kosztu, powtarzalne),
  (B) żywy klucz z limitem dziennym i budżetem u dostawcy. Rekomendacja: A w demie publicznym, B tylko
  na bloga i wewnętrznie. Decyzja człowieka.
- [ ] **Krok 3:** po decyzji wdrożyć wybrany wariant; klucz wprowadza człowiek w panelu (nie w repo).

### Task D2: Publikowanie wpisów przez API **[ZGODA: token]**

- [ ] **Krok 1:** na blogu (po A5) włączyć `MODULE_ARTICLE_API`, człowiek tworzy token Sanctum z
  `articles:write`.
- [ ] **Krok 2:** skrypt pokazowy `starter-demos/scripts/demo-publish-article.sh` wysyła `POST /api/articles`
  zgodnie z `content-api.openapi.yaml`, token z zmiennej środowiskowej; domyślnie wersja robocza, nie publikacja.
- [ ] **Krok 3:** nagrać przebieg (skrypt → wpis w panelu → strona publiczna) jako materiał pokazowy.
  W demach publicznych API pozostaje zablokowane (ryzyko 4).

### Task D3: Realne liczby z bloga (Search Console i PageSpeed) **[ZGODA: konta Google]**

- [ ] **Krok 1:** podłączyć Search Console bloga w panelu (`/search-stats/connection`); człowiek autoryzuje.
- [ ] **Krok 2:** uruchomić `CheckPageSpeedCommand` na blogu; zapisać wyniki w `PagespeedResult`.
- [ ] **Krok 3:** po 2–4 tygodniach zebrać agregaty (wyświetlenia, kliknięcia, wyniki CWV) do eksportu
  statycznego `starter-demos/docs/blog-metrics.json` — bez zapytań ani adresów użytkowników.
- [ ] **Krok 4:** **uczciwie opisać ograniczenie:** Search Console to ruch z wyszukiwarki, nie wszystkie
  odsłony. Jeśli klient ma oczekiwać „odwiedzin”, osobna decyzja o analityce (np. własny licznik lub
  zewnętrzne narzędzie) — poza tym planem.

### Task D4: Pokaz liczb w demach

- [ ] Strona/sekcja „Wyniki” w ofercie pokazuje metryki z `blog-metrics.json` z podpisem źródła i daty;
  PageSpeed per demo mierzony lokalnie (`CheckPageSpeedCommand`) i zapisany w `feature-coverage.md`.

---

## Etap E — odświeżenie dem

### Task E1: Podbicie `STARTER_REF`

- [ ] Osobny PR w `starter-demos` (README: podbicie to osobny PR): nowy pełny SHA, `scripts/test-assemble.sh`,
  `scripts/local.sh up` dla pięciu zestawów, ponowny przebieg E2E per zestaw. Odbiór wizualny człowieka.

---

## Samoocena planu

- **Pokrycie życzeń:** mapa (B1), inne funkcje (B2–B3), panel/zrzuty (C), klucze AI (D1), API wpisów (D2),
  analityka i PageSpeed (D3–D4), blog najpierw (A). Brak luk.
- **Niewiadome do rozstrzygnięcia zanim ruszymy:** A0 (co z bloga trafia do startera), wybór wariantu AI (D1),
  forma publicznego panelu (C2), czy „analityka” ma oznaczać odsłony (D3 krok 4).
- **Granice agenta:** deploy, tokeny, klucze, konta Google, backup/restore prod i merge — człowiek.

## Pytania do człowieka (blokują, nie wszystkie naraz)

1. Czy blog przełączamy na nową bazę kodu in-place (merge z `upstream`), czy świeża instalacja startera
   + import tylko bazy (doc 20 mówi „wyłącznie z bazy”)? Plan zakłada merge; świeża instalacja zmienia A2–A3.
2. AI w publicznych demach: nagrane odpowiedzi czy żywy klucz z limitem?
3. Czy „prawdziwe liczby” mają obejmować odsłony (wymaga osobnego narzędzia), czy wystarczy Search Console + PageSpeed?
