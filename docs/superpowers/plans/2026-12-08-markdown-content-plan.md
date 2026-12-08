# Plan implementacji — konwencja markdown dla treści (faza 1.2)

Data: 2026-12-08 · Gałąź: `feat/markdown-content` (z `feat/spatie-permissions`)
Spec: [2026-12-07-markdown-content-design.md](../specs/2026-12-07-markdown-content-design.md)
Status: plan do akceptacji właściciela. Realizacja zaczyna się dopiero po akceptacji.

## Jak wykonujemy plan

- TDD: każde zadanie zaczyna się od testu, który pada, potem implementacja i test zielony.
- Jeden commit na zadanie: Conventional Commits, tytuł do 72 znaków, linie treści do 100 znaków, opis po angielsku.
- Staging tylko plików zadania (`git add <ścieżki>`). Zakaz `git add .`, `git add -A`, `git commit -a`, `--no-verify`, `LEFTHOOK=0`.
- Po zmianach PHP: `docker compose exec -T app vendor/bin/pint --dirty --format agent`.
- Migracje tylko addytywne: `make artisan ARGS='migrate --no-interaction'`. Zakaz `migrate:fresh`, `migrate:reset`, `migrate:refresh`, `migrate:rollback`, `db:seed`.
- Push, PR i merge wykonuje człowiek.
- Każda faza kończy się własnymi testami; pełny zestaw bramek jest w fazie 7.

## Punkty, których implementujący nie może zgadywać

1. Niezmiennik formatu (co najwyżej jedno z `body` / `body_markdown` niepuste) egzekwujemy regułami closure na obu polach, nie regułą `prohibited` — formularz wysyła oba klucze z wartością `null`, więc `prohibited` dawałby fałszywe błędy. Test feature sprawdza oba kierunki.
2. `MarkdownText::replace()` działa na źródłowym markdownzie: wartości segmentów wyszukuje w przód od kursora. Brak dopasowania (escaping, encje HTML) rzuca wyjątek i nic nie zapisuje.
3. `MarkdownText::segments()` zbiera węzły tekstowe AST w kolejności dokumentu; bloki kodu i inline code nie są segmentami.
4. `body_markdown` zapisujemy bez modyfikacji treści. Jedyna normalizacja to końce linii do LF.
5. Wersja `@tiptap/markdown` jest przypięta dokładnie (bez `^`), bo pakiet jest betą.
6. Progu `check:budget` nie wolno podnieść. Jeśli nowy bundl go przekracza, zatrzymujemy się i raportujemy właścicielowi.
7. Stare wiersze z Tiptap JSON nie są konwertowane ani modyfikowane.
8. `BuildContentExport::VERSION` podbijamy tylko wtedy, gdy istnieje importer walidujący wersję eksportu — sprawdź przed zmianą.

## Faza 1 — dane i kontrakt serwerowy

### 1.1 Kolumna `body_markdown`, modele i format

Pliki: nowa migracja `database/migrations/<data>_add_body_markdown_to_content_translations.php`,
`app/Enums/ContentFormat.php`, `app/Models/PageTranslation.php`, `app/Models/ArticleTranslation.php`,
`tests/Unit/ContentFormatTest.php`.

- Migracja dodaje `text('body_markdown')->nullable()` do `page_translations` i `article_translations`. Nic więcej.
- Modele: `body_markdown` w `#[Fillable]`, cast `string`, metoda `contentFormat(): ContentFormat`.
- Enum: `Tiptap`, `Markdown`.

Test: `contentFormat()` zwraca `Markdown` dla niepustego `body_markdown`, `Tiptap` dla pustego (również przy `body` = null).

Weryfikacja: `make artisan ARGS='migrate --no-interaction'`, `make test ARGS='--filter=ContentFormatTest'`.

Commit: `feat(content): add the markdown body column and format enum`.

### 1.2 `MarkdownText`

Pliki: `app/Services/Content/MarkdownText.php`, `tests/Unit/MarkdownTextTest.php`.

Kontrakt: `plainText(string): string`, `summary(string, int $limit = 160): ?string`,
`links(string): list<string>`, `mediaIds(string): list<int>`, `segments(string): list<string>`,
`replace(string, list<string>): string`.

- Parser: `GithubFlavoredMarkdownConverter` z `html_input => 'strip'` i `allow_unsafe_links => false`.
- `summary()` bierze pierwszy niepusty akapit najwyższego poziomu, zwija białe znaki i skraca na granicy słowa — jak `RichTextRenderer::summary()`.
- `links()` zwraca wyłącznie `http` / `https` / `mailto`.
- `mediaIds()` zwraca id z `![...](media:<id>)`.
- `replace()` rzuca `InvalidArgumentException` przy rozjazdzie liczby segmentów albo braku dopasowania w źródle.

Test: nagłówki, listy, blok kodu, link `javascript:`, obraz `media:12`, obraz z adresem URL, escapowany tekst (replace → wyjątek), pusty markdown.

Weryfikacja: `make test ARGS='--filter=MarkdownTextTest'`.

Commit: `feat(content): add markdown text helpers`.

### 1.3 Reguła `MarkdownDocument`

Pliki: `app/Rules/MarkdownDocument.php`, `tests/Unit/MarkdownDocumentTest.php`.

- Limit 200 000 bajtów → naruszenie `too_large`.
- Każde `media:<id>` musi wskazywać na czysty obraz z wariantami → inaczej `invalid_image`.
- Obraz z adresem URL → `invalid_image`.
- Linki nie są walidowane po stronie serwera (decyzja D9 w spec).

Komunikaty: `admin.pages.validation.bodyTooLarge`, `admin.richText.imageInvalid`, `admin.pages.validation.bodyInvalid`.

Weryfikacja: `make test ARGS='--filter=MarkdownDocumentTest'`.

Commit: `feat(content): validate markdown bodies on save`.

### 1.4 Reguły formularzy stron i artykułów

Pliki: `app/Http/Requests/Admin/Pages/PageTranslationRules.php`,
`app/Http/Requests/Admin/Articles/ArticleInputRules.php`,
`app/Data/Content/PageTranslationInputData.php`, `app/Data/Content/ArticleTranslationInputData.php`,
`app/Data/Admin/Pages/PageTranslationFormData.php`, `app/Data/Admin/Articles/ArticleTranslationFormData.php`,
`tests/Feature/Admin/AdminPageMutationTest.php`, `tests/Feature/Admin/AdminArticleTest.php`.

- `translations.{locale}.body_markdown`: `[$skip, 'nullable', 'string', new MarkdownDocument(...), closure]`, gdzie closure kończy się błędem, gdy `body` jest niepuste.
- `translations.{locale}.body`: obecna reguła plus closure, który kończy się błędem, gdy `body_markdown` jest niepuste.
- Input data i form data dostają `?string $bodyMarkdown`; `blank()` i `fromTranslation()` uwzględniają nowe pole.

Test: zapis markdown, zapis JSON, odrzucenie obu naraz, odrzucenie obrazu z URL, odrzucenie nieczystego `media:`.

Weryfikacja: `make test ARGS='--filter=AdminPageMutationTest'` i `make test ARGS='--filter=AdminArticleTest'`.

Commit: `feat(content): accept markdown bodies in page and article forms`.

## Faza 2 — zapis, historia, eksport, duplikacja

### 2.1 Akcje Create i Update

Pliki: `app/Actions/Content/CreatePage.php`, `UpdatePage.php`, `CreateArticle.php`, `UpdateArticle.php`, testy feature.

- `body` przechodzi `RichTextRenderer::sanitize()` jak dziś.
- `body_markdown` jest zapisywany z normalizacją końców linii do LF.
- Audit log redaguje treść, gdy `body` lub `body_markdown` jest `dirty`.

Commit: `feat(content): persist markdown bodies in content actions`.

### 2.2 Rewizje treści

Pliki: `app/Services/Content/ContentSnapshots.php` (`capture()` dopisuje `body_markdown`),
`app/Actions/Content/RestoreContentRevision.php` (logika bez zmian — `fill()` obejmie nowe pole, o ile jest w `#[Fillable]`),
`tests/Feature/Admin/ContentRevisionTest.php`.

Test: snapshot i przywrócenie markdownu; przywrócenie nie psuje wiersza legacy JSON.

Commit: `feat(content): snapshot and restore markdown bodies`.

### 2.3 Duplikacja

Pliki: `app/Actions/Content/DuplicatePage.php`, `app/Actions/Content/DuplicateArticle.php`,
`tests/Feature/Admin/PageDuplicateTest.php`, `tests/Feature/Admin/ArticleDuplicateTest.php`.

Commit: `feat(content): copy markdown bodies when duplicating`.

### 2.4 Eksport

Pliki: `app/Actions/Content/BuildContentExport.php` (stała `TRANSLATION`, ewentualnie `VERSION`), test eksportu.

Commit: `feat(content): export markdown bodies`.

### 2.5 Sprzątanie demo

Pliki: `app/Support/DemoContent/DemoMedia.php`, test demo.

- Referencje `media:` z `body_markdown` chronią asset przed usunięciem tak samo jak `mediaId` z JSON.

Commit: `feat(content): keep demo media referenced from markdown`.

## Faza 3 — render publiczny

### 3.1 Zależności i prymityw `MarkdownContent`

Pliki: `package.json`, `resources/js/design-system/primitives/markdown-content.tsx`,
`markdown-sanitize-schema.ts`, `markdown-media-image.tsx`, `markdown-code-block.tsx`, `markdown-typography.ts`,
`resources/js/lib/markdown/remark-media-image.ts`,
`resources/js/lib/markdown/remark-heading-id.ts`, `resources/js/lib/markdown/rehype-normalize-heading-ids.ts`,
testy `markdown-content.test.tsx`.

- Wersje z bloga: `react-markdown` ^10, `remark-gfm` ^4, `rehype-slug` ^6,
  `rehype-autolink-headings` ^7, `rehype-highlight` ^7, `rehype-sanitize` ^6, `highlight.js` ^11.
  `@tiptap/markdown` przypięta dokładnie.
- Kolejność pluginów jak w spec: remark (`gfm`, `heading-id`, `media-image`) → rehype (`slug`,
  normalizacja id, `autolink-headings`, `highlight`) → `rehype-sanitize`.
- Schemat sanityzacji: `clobberPrefix: ''`, zachowane `className` / `id`,
  `protocols.href = ['http', 'https', 'mailto']`, `data-media-id` dozwolone na `img`.
- `remark-media-image` zamienia `![alt](media:<id>)` na `img[data-media-id]` bez `src`,
  a każdy obraz z adresem URL usuwa.
- `MarkdownMediaImage` buduje `<picture>` z `MediaImageData`; nieznane id → nic nie renderuje.
- `pre` renderuje komponent bloku kodu z etykietą języka i kopiowaniem.
- Typografia to osobny token `markdownTypography`; `richTextTypography` bez zmian.

Test: nagłówki z id i kotwicą, link `javascript:` usunięty, obraz `media:` jako `<picture>`,
obraz z URL pominięty, blok kodu z etykietą języka, surowy HTML pominięty, tabela GFM.

Weryfikacja: `make npm ARGS='run types:check'`, `make npm ARGS='run test:ui'`.

Commit: `feat(ui): add the markdown content primitive`.

### 3.2 `ContentBody`

Pliki: `resources/js/design-system/primitives/content-body.tsx`,
`resources/js/design-system/primitives/index.ts`, test.

- `bodyMarkdown` niepuste → `MarkdownContent`; w przeciwnym razie `RichTextContent`.

Commit: `feat(ui): add the content body format switch`.

### 3.3 Propsy publiczne i kontrolery

Pliki: `app/Data/Content/PublicPageData.php`, `app/Data/Content/PublicArticleData.php`,
`app/Http/Controllers/Content/PublicPageController.php`, `app/Http/Controllers/Content/PublicArticleController.php`,
`app/Services/Content/ContentPreviewRenderer.php`,
`tests/Feature/Content/PublicPageTest.php`, `tests/Feature/Content/PublicArticleTest.php`,
`tests/Feature/Admin/ContentPreviewTest.php`.

- `fromTranslation()` przyjmuje `bodyHtml`, `bodyMarkdown` i `bodyMedia`.
- `bodyMedia` to mapa `id => MediaImageData` zbudowana z czystych assetów.
- Fallback meta description dla markdown pochodzi z `MarkdownText::summary()`.
- Podgląd admina idzie tą samą ścieżką co strona publiczna.

Commit: `feat(content): pass markdown and media to public screens`.

### 3.4 Ekrany publiczne

Pliki: `resources/js/pages/pages/show.tsx`, `resources/js/pages/articles/show.tsx`.

- `ContentBody` zastępuje `RichTextContent`.
- `resources/js/pages/public/services/show.tsx` i `.../projects/show.tsx` bez zmian — dostają `bodyHtml: null`.

Weryfikacja: `make npm ARGS='run types:check'`, testy publiczne z 3.3.

Commit: `feat(ui): render markdown bodies on public screens`.

## Faza 4 — panel

### 4.1 Strażnik round-trip

Pliki: `resources/js/lib/markdown/markdown-guard.ts`, test.

- `canEditVisually(markdown)` parsuje markdown do JSON i serializuje z powrotem przez `MarkdownManager`
  (bez tworzenia edytora), po czym porównuje znormalizowane stringi.
- Wynik: `{ ok: true }` albo `{ ok: false, reason }`; powody obejmują tabelę, surowy HTML, przypis,
  link spoza allowlisty i obraz z adresem URL.

Commit: `feat(ui): guard the visual markdown mode with a round trip check`.

### 4.2 `MarkdownEditor`

Pliki: `resources/js/design-system/primitives/markdown-editor.tsx` (ładowany leniwie), test.

- `StarterKit` z `codeBlock: true`, `heading.levels` 1–6 (pasek narzędzi nadal h2–h4), link jak dziś.
- Rozszerzenie `Markdown` z `@tiptap/markdown`.
- Węzeł obrazu z DAM dostaje `parseMarkdown` i `renderMarkdown` dla `![alt](media:<id>)`.
- `onChange` zwraca markdown z `editor.getMarkdown()`.

Commit: `feat(ui): add the tiptap markdown editor`.

### 4.3 `MarkdownField`

Pliki: `resources/js/design-system/primitives/markdown-field.tsx`,
`resources/js/design-system/primitives/index.ts`,
`lang/en/admin.php`, `lang/pl/admin.php`, `lang/de/admin.php`, testy dostępności.

- Tryb źródła: `TextareaField` plus podgląd przez `MarkdownContent` z debounce.
- Tryb wizualny: `MarkdownEditor`; domyślny, gdy strażnik przechodzi.
- Zablokowany tryb wizualny pokazuje powód i zostawia tryb źródła.
- Ukryty input wysyła wartość markdown; etykiety z `admin.markdown.*` w trzech językach.

Commit: `feat(ui): add the markdown field with source and visual modes`.

### 4.4 Formularze stron i artykułów

Pliki: `resources/js/design-system/primitives/resource-form.tsx`,
`resources/js/pages/admin/pages/page-form.tsx`, `resources/js/pages/admin/articles/article-form.tsx`, testy.

- `ResourceFormValues` i unia pól dostają `type: 'markdown'`.
- Tłumaczenie bez `body` pokazuje pole markdown; tłumaczenie z `body` pokazuje obecne pole rich text.
- Submit wysyła `body: null` albo `body_markdown: null` zależnie od formatu; pusty markdown → `null`.

Commit: `feat(ui): edit markdown bodies in page and article forms`.

### 4.5 Demo design systemu i rejestr komponentów

Pliki: `resources/js/pages/admin/design-system/sections/content-media.tsx`,
`docs/foundation/13-component-registry.md`.

Weryfikacja: `make npm ARGS='run check:ui-contract'`, `make npm ARGS='run check'`.

Commit: `docs(ui): register the markdown primitives`.

## Faza 5 — asystenci i raport jakości

### 5.1 Raport jakości

Pliki: `app/Services/Content/ContentQualityReport.php`, `tests/Feature/Admin/ContentQualityTest.php`.

- Dla markdown linki pochodzą z `MarkdownText::links()`, a „pusta treść” z `MarkdownText::summary()`.
- Brakujące referencje `media:` są zgłaszane jako ostrzeżenie.

Commit: `feat(content): report quality issues in markdown bodies`.

### 5.2 Asystent tłumaczeń

Pliki: `app/Http/Requests/Admin/Assistant/SuggestTranslationRequest.php`,
`app/Http/Controllers/Admin/Assistant/TranslationSuggestionController.php`,
`resources/js/hooks/use-translation-assist.ts`, `tests/Feature/Admin/AssistantTranslationTest.php`.

- Request przyjmuje `body` albo `body_markdown`; limit 10 000 znaków liczony z segmentów właściwego formatu.
- Kontroler podmienia segmenty przez `TextSegments` albo `MarkdownText`; liczba segmentów musi się zgadzać.
- Hook wysyła markdown jako tekst i przyjmuje markdown w drafcie.

Commit: `feat(ai): translate markdown bodies by segments`.

### 5.3 Asystent SEO

Pliki: `resources/js/hooks/use-seo-meta-assist.ts`, test.

- Dla markdown wejściem jest surowy markdown, bez konwersji struktury.

Commit: `feat(ai): feed markdown to the seo meta assistant`.

## Faza 6 — generator zasobów

### 6.1 Typ pola `markdown`

Pliki: `app/Support/ResourceGenerator/ResourceField.php`, `app/Console/Commands/MakeAdminResourceCommand.php`.

- `TYPES` dostaje `markdown`; `isListed()` i `isExported()` traktują go jak `richtext`.

Commit: `feat(generator): accept the markdown field type`.

### 6.2 Renderer, stuby i testy generatora

Pliki: `app/Support/ResourceGenerator/ResourceRenderer.php`,
`stubs/resource/public.controller.stub`, `public.data.stub`, `react.public-show.stub`, `react.form.stub`,
`data.form.stub`, `request.store.stub`, `request.update.stub`, `migration.stub`, `factory.stub`, `model.stub`,
`tests/Feature/Console/MakeAdminResourceCommandTest.php`.

- Migracja: `text('body_markdown')->nullable()`.
- Walidacja: reguła `MarkdownDocument`.
- Fabryka generuje przykładowy markdown; data class ma `bodyMarkdown`.
- Formularz React dostaje pole `markdown`; publiczne dane `bodyMarkdown` i `bodyMedia`;
  stub `react.public-show` używa `ContentBody`.

Weryfikacja: `make test ARGS='--filter=MakeAdminResourceCommandTest'`, `make generator-smoke`.

Commit: `feat(generator): generate markdown content fields`.

## Faza 7 — bramki, e2e, dokumentacja

### 7.1 Pełne bramki

Każdą komendę uruchamiamy osobno i sprawdzamy kod wyjścia:

- `docker compose exec -T app vendor/bin/pint --dirty --format agent`
- `docker compose exec -T app vendor/bin/phpstan analyse --no-progress --memory-limit=1G`
- `make npm ARGS='run types:check'`
- `make npm ARGS='run check'`
- `make npm ARGS='run check:ui-contract'`
- `make npm ARGS='run check:budget'` — raport; progu nie podnosimy
- `make test ARGS='--compact'`

Commit: `chore: pass the quality gates` (tylko jeśli były poprawki).

### 7.2 E2E

Pliki: `tests/e2e/articles.spec.ts`, `tests/e2e/hydration.spec.ts`.

- Artykuł z markdown renderowany w SSR bez mismatchy hydratacji.
- Istniejące scenariusze dla JSON bez regresji.

Weryfikacja: `make e2e`, potem `cat test-results/.last-run.json`.

Commit: `test(e2e): cover markdown bodies on public pages`.

### 7.3 Dokumentacja

Pliki: `docs/foundation/02-security-and-access.md` (ADR: walidacja referencji i sanityzacja przy renderze),
`docs/foundation/05-design-system-and-frontend.md` (ADR-019: nowe prymitywy),
`docs/foundation/07-package-decision-record.md` (`@tiptap/markdown`, react-markdown),
`docs/foundation/13-component-registry.md`, `docs/panel/README.md`,
`docs/foundation/20-starter-modules-and-blog-migration.md` (status fazy 1.2).

Commit: `docs: record the markdown content convention`.

## Definition of Done

- `body_markdown` istnieje w obu tabelach, a żaden istniejący wiersz nie został zmieniony.
- Strona i artykuł z markdown renderują się publicznie w SSR; stary JSON renderuje się jak dotąd.
- Edytor ma oba tryby, a strażnik blokuje tryb wizualny dla treści spoza schematu.
- Wszystkie bramki z 7.1 i 7.2 są zielone.
- Dokumentacja zaktualizowana; PR zakłada człowiek.

## Ryzyka do obserwacji w trakcie

- `@tiptap/markdown` jest betą: każdy problem z round-tripem zgłaszamy, nie obchodzimy.
- Budżet bundla: `check:budget` może wymagać decyzji właściciela (zawężenie języków `highlight.js` albo shiki).
- Fazy 1–2 są niezależne od frontendu i mogą być realizowane najpierw.
