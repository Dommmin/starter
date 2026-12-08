# Rozszerzenia artykułów — plan implementacji

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** serie, powiązane i sąsiednie wpisy, czas czytania, spis treści i ramki CTA, zarządzane w panelu.

**Architecture:** standardowy Laravel jak przy tagach (controller → FormRequest → Action → Data), bez nowego modułu i uprawnień. Strona artykułu dostaje jeden payload `ArticleExtrasData` z `BuildArticleExtras`; UI to nowe prymitywy DS.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia v3 + React 19, Pest, Vite+ (vitest), Playwright.

**Spec:** `docs/superpowers/specs/2026-12-08-article-extras-design.md`

## Global Constraints

- Zgoda HIGH-RISK obejmuje dokładnie: tabele `article_series`, `article_ctas`, `article_cta_tag`; kolumny `articles.series_id`, `articles.series_part`, `site_settings.article_display`. Inna zmiana schematu = stop i pytanie.
- Bez nowych uprawnień i paczek. Serie i ramki: `articles.view_any|view` (lista i odczyt), `articles.create|update`, `articles.delete` (usuwanie).
- UI tylko przez prymitywy DS (ADR-019); light i dark; en/pl/de; `export * from` w barrelu.
- Łączny JS strony publicznej ≤ 400 KB; przekroczenie = stop i pytanie.
- Komendy tylko przez `make`. Commity: Conventional Commits po angielsku, na `feat/article-extras`, bez push.
- Czas czytania 200 słów/min w górę, min. 1. Spis treści od 3 nagłówków H2. Powiązane: maks. 3.
- Adres przycisku CTA: ścieżka względna (`/…`, nie `//`) albo `http(s)`.

## Review Focus

1. Szkic, wpis zaplanowany, z kosza lub w innym języku nie pojawia się w serii, powiązanych ani sąsiednich (testy w zadaniu 3).
2. Dwa wpisy z tą samą datą publikacji: sąsiedzi się nie zapętlają i nie wskazują bieżącego (zadanie 3).
3. Nagłówek `##` w bloku kodu nie trafia do spisu treści; dwa identyczne nagłówki prowadzą w różne miejsca (zadanie 4).
4. Ramka CTA bez treści w języku czytelnika nie jest pokazywana ani mieszana z innym językiem; `javascript:` i `//host` odrzucone (zadanie 5).
5. Usunięcie serii, ramki lub tagu nie psuje strony artykułu ani formularza (zadania 1, 2, 5).

---

### Task 1: Serie — dane i panel

**Files:**
- Create: `database/migrations/*_create_article_series_table.php` (`name` json, timestamps), `*_add_series_to_articles.php` (`series_id` nullable FK nullOnDelete, `series_part` unsignedSmallInteger nullable)
- Create: `app/Models/ArticleSeries.php` (+factory, seeder), `app/Policies/ArticleSeriesPolicy.php`, `app/Actions/ArticleSeries/SaveArticleSeries.php`, `app/Http/Controllers/Admin/ArticleSeries/ArticleSeriesController.php`, `app/Http/Requests/Admin/ArticleSeries/SaveArticleSeriesRequest.php`, `app/Data/Admin/ArticleSeries/*`, `resources/js/pages/admin/article-series/{index,create,edit,form}.tsx`
- Modify: `app/Models/Article.php` (`series()`), `app/Enums/AuditAction.php` (`article_series.created|updated|deleted`), `routes/admin.php`, `admin-layout.tsx`, `lang/{en,pl,de}/admin.php`, `docs/panel/README.md`
- Test: `tests/Feature/Admin/ArticleSeriesTest.php`

**Interfaces:**
- Produces: `ArticleSeries` (`name: array<string,string>`, `nameIn(string $locale, string $fallback): string`, `articles(): HasMany`); trasy `admin.article-series.{index,create,store,edit,update,destroy}`.
- Wzorzec 1:1: tagi (`SaveTag`, `SaveTagRequest`, `TagController`, `pages/admin/tags`), bez sluga i importu; nazwa wymagana w języku domyślnym, maks. 120.

- [ ] Testy (czerwone): redaktor tworzy i zmienia serię; brak nazwy w języku domyślnym → błąd `name.en`; viewer: lista 200, zapis i usunięcie 403 bez zmian; redaktor nie usuwa (403), admin usuwa i artykuł zostaje z `series_id === null`; nieaktualne `updated_at` → błąd `conflict`; audyt zapisuje akcję.
- [ ] `make test ARGS='--filter=ArticleSeries'` → FAIL
- [ ] Implementacja
- [ ] `make test ARGS='--filter=ArticleSeries'` → PASS; `make artisan ARGS='typescript:transform'`; `make check`
- [ ] Commit `feat(content): manage article series in the panel`

### Task 2: Seria w formularzu artykułu

**Files:**
- Modify: `ArticleInputRules`, `Store/UpdateArticleRequest`, `ArticleController`, `CreateArticle`, `UpdateArticle`, `DuplicateArticle`, `ArticleFormData`, edytor (`ArticleEditorData` + lista serii), `article-form.tsx` (+fixture testu), `lang/*/admin.php`
- Test: `tests/Feature/Admin/ArticleSeriesAssignmentTest.php`

**Interfaces:**
- Consumes: `ArticleSeries` z zadania 1.
- Produces: pola żądania `series_id: ?int`, `series_part: ?int (1..999)`; `ArticleFormData::$seriesId`, `$seriesPart`.

- [ ] Testy: zapis serii i numeru; numer wymagany, gdy wybrano serię, i czyszczony bez serii; ten sam numer u innego artykułu serii → błąd `series_part` bez zmian (kosz nie blokuje numeru); żądanie bez tych pól nie zmienia przypisania; duplikat artykułu bez serii; usunięta seria w żądaniu → błąd `series_id`.
- [ ] FAIL → implementacja → PASS → `make check`
- [ ] Commit `feat(content): assign articles to a series`

### Task 3: Czas czytania, seria, powiązane, sąsiednie i przełączniki

**Files:**
- Create: `database/migrations/*_add_article_display_to_site_settings.php` (json nullable), `app/Data/Content/{ArticleExtrasData,ArticleLinkData,ArticleSeriesData}.php`, `app/Services/Content/ReadingTime.php`, `app/Actions/Content/BuildArticleExtras.php`, prymitywy `article-series-box.tsx`, `article-neighbours.tsx`, `related-articles.tsx`
- Modify: `ArticleRepository`, `PublicArticleController`, `PublicArticleData` (`extras`), `articles/show.tsx`, ustawienia strony (model, request, action, Data, ekran), `lang/*`, rejestr komponentów (dok. 13, 05)
- Test: `tests/Unit/ReadingTimeTest.php`, `tests/Feature/Content/ArticleExtrasTest.php`

**Interfaces:**
- Produces: `ReadingTime::minutes(?string $html, ?string $markdown): int`; `BuildArticleExtras::handle(ArticleTranslation $translation, ?string $bodyHtml, ?string $bodyMarkdown, bool $preview = false): ArticleExtrasData` z polami `readingMinutes: ?int`, `series: ?ArticleSeriesData{name, parts: list<{part:int,title,url,isCurrent}>}`, `related: list<ArticleLinkData{title,url,publishedAt}>`, `previous: ?ArticleLinkData`, `next: ?ArticleLinkData`; `SiteSetting::articleDisplay(): array{reading_time: bool, toc: bool, related: bool, neighbours: bool}` (null = wszystkie true).
- Repozytorium: `seriesParts`, `related(ArticleTranslation, 3)` (wspólne tagi malejąco, potem `published_at` malejąco), `neighbours` (porządek `published_at`, remis po `id`). Zawsze `published()` + ten sam `locale`.

- [ ] Testy: `ReadingTime` — 0 słów → 1, 200 → 1, 201 → 2, adresy linków i znaczniki nie są liczone, polskie znaki liczone; feature — Review Focus 1 i 2; seria z jedną widoczną częścią → `series === null`; brak tagów → `related === []`; wyłączony przełącznik → pole puste; podgląd → tylko czas czytania; zapytania nie rosną z liczbą części.
- [ ] FAIL → implementacja → PASS; test dostępności prymitywów (nagłówki, `aria-current` bieżącej części); `make check`, `make npm ARGS='run check:ui-contract'`, `make assets`, `make npm ARGS='run check:budget'`
- [ ] Commit `feat(content): show series, related and neighbouring articles`

### Task 4: Spis treści

**Files:**
- Create: `app/Services/Content/ArticleHeadings.php`, prymityw `table-of-contents.tsx`
- Modify: `ArticleExtrasData` (`headings: list<string>`), `BuildArticleExtras`, `articles/show.tsx` (kontener treści `id="article-body"`)
- Test: `tests/Unit/ArticleHeadingsTest.php`, `table-of-contents.accessibility.test.tsx`

**Interfaces:**
- Produces: `ArticleHeadings::of(?string $html, ?string $markdown): list<string>` (H2 jako czysty tekst; pusta lista przy mniej niż 3 lub wyłączonym przełączniku w `BuildArticleExtras`); `TableOfContents({ headings, containerId, label })`.
- Tytuły renderuje SSR; po hydratacji n-ty wpis dostaje `href="#id"` n-tego `h2` w kontenerze (brak `id` → nadaj `section-n`). Gdy liczba `h2` w DOM różni się od listy, zostają same tytuły.

- [ ] Testy: `##` w bloku kodu pomijane, formatowanie i linki w nagłówku zredukowane do tekstu, `<h2>` z HTML; komponent — linki po zamontowaniu, dwa identyczne nagłówki → różne `href`, niezgodna liczba → brak linków.
- [ ] FAIL → implementacja → PASS → `make check`, `check:budget`
- [ ] Commit `feat(content): add a table of contents to articles`

### Task 5: Ramki CTA

**Files:**
- Create: `database/migrations/*_create_article_ctas_table.php` (`content` json, `is_default` bool, `enabled` bool, `sort_order` unsignedSmallInteger, timestamps; `article_cta_tag` z kaskadą), `app/Models/ArticleCta.php` (+factory, seeder), `ArticleCtaPolicy`, `app/Actions/ArticleCtas/SaveArticleCta.php`, controller, request, Data, `resources/js/pages/admin/article-ctas/{index,create,edit,form}.tsx`, prymityw `article-cta.tsx`
- Modify: `AuditAction` (`article_cta.created|updated|deleted`), `routes/admin.php`, `admin-layout.tsx`, `BuildArticleExtras` (`cta: ?{title,text,buttonLabel,url}`), `articles/show.tsx`, `lang/*`, `docs/panel/README.md`
- Test: `tests/Feature/Admin/ArticleCtaTest.php`, `tests/Feature/Content/ArticleCtaSelectionTest.php`

**Interfaces:**
- `content[locale] = {title (≤120), text (≤400), button_label (≤60), url (≤2048)}`; język domyślny wymagany, inny: wszystkie cztery albo żadne.
- Wybór: włączona ramka z treścią w języku czytelnika, pasująca tagiem, najniższy `sort_order`, potem `id`; inaczej domyślna spełniająca te warunki; inaczej `null`. Zapis ramki domyślnej zdejmuje flagę z pozostałych.

- [ ] Testy: CRUD i odmowy jak w zadaniu 1; Review Focus 4 i 5; kolejność i domyślna; podgląd bez CTA.
- [ ] FAIL → implementacja → PASS → `make check`, `check:ui-contract`
- [ ] Commit `feat(content): add call to action boxes under articles`

### Task 6: E2E, wygląd i dokumentacja

**Files:**
- Create: `tests/e2e/article-extras.spec.ts`
- Modify: `docs/foundation/20-…` (status 1.9), `02` bez zmian, `docs/panel/README.md`, `16-new-client-runbook.md`

- [ ] E2E: admin zakłada serię i ramkę, publikuje dwie części; gość widzi spis (klik przewija), serię, sąsiednie, ramkę; test hydratacji obejmuje taki artykuł.
- [ ] Zrzuty telefon/komputer × jasny/ciemny z przebiegu E2E, obejrzane i usunięte przed commitem.
- [ ] `make e2e`, `make check`, `make test-mysql`, `make test-pgsql`, `make npm ARGS='run build:ssr'` + `make npm ARGS='run test:ssr'`, `make generator-smoke`, `python3 -m unittest discover -s tests/ai`
- [ ] Commit `docs(content): document and verify the article extras`
