# Konwencja markdown dla treści stron i artykułów — projekt (faza 1.2)

Data: 2026-12-07 · Gałąź robocza: `feat/markdown-content` (na bazie `feat/spatie-permissions`)
Status: projekt zaakceptowany przez właściciela 2026-12-07. Dokument nie jest zgodą na
implementację ani na migrację produkcyjną — plan implementacji powstaje osobno.

## Cel i kontekst

Faza 1.2 z [dokumentu 20](../../foundation/20-starter-modules-and-blog-migration.md): treść
artykułów i stron ma obsługiwać konwencję markdown z bloga, przy zachowaniu edytora Tiptap.
Starter jest bazą dla wszystkich nowych aplikacji klientów, a blog jest pierwszym konsumentem,
więc konwencja musi być jedna i przewidywalna.

### Decyzje właściciela (2026-12-07)

1. Tiptap zostaje; treści są obsługiwane zarówno w markdown, jak i w Tiptap.
2. Edycja ma dwa tryby z przełącznikiem: wizualny (Tiptap) i źródło markdown.
3. Zmiana obejmuje strony i artykuły.
4. Istniejące treści zapisane jako Tiptap JSON zostają; render zależy od formatu.
5. Render publiczny: React + SSR, pipeline bloga.
6. Obrazy w markdown: własna składnia `media:<id>`.
7. Asystent tłumaczeń dla markdown: segmenty tekstu z AST.
8. Akcja „Konwertuj do markdown” dla starych treści **nie** wchodzi w zakres 1.2.

### Stan obecny (fakty z rozpoznania)

- `body` to kolumna `json` z castem `JsonArray` w `page_translations` i `article_translations`.
- Render publiczny: `RichTextRenderer` (tiptap-php) → prop `bodyHtml` → `RichTextContent`
  (`dangerouslySetInnerHTML`). JSON Tiptap nie opuszcza backendu.
- Zamknięta schematem edytora: 11 typów węzłów, nagłówki h2–h4, brak bloków kodu, obrazy tylko
  jako referencje DAM (`mediaId` + `alt`; URL-e nie są zapisywane), linki `http`/`https`/`mailto`.
- Konsumentów `body` jest ok. 40 (walidacja, sanityzacja przy zapisie, snapshoty rewizji,
  duplikacja, eksport, podgląd, raport jakości, asystenci AI, sprzątanie demo, formularze,
  generator zasobów). Wyszukiwarka, sitemapa i `llms.txt` treści nie indeksują.
- SSR Inertia jest włączony, więc komponent React renderujący markdown trafi do pierwszego HTML.
- `@tiptap/markdown` (3.35.x) jest oficjalnym, dwukierunkowym mostem markdown dla Tiptap v3
  (parser marked.js), pozwala definiować `parseMarkdown` / `renderMarkdown` / własny tokenizer
  dla niestandardowych węzłów. Jest oznaczony jako beta.

## Decyzje projektowe

| # | Decyzja | Uzasadnienie |
|---|---------|--------------|
| D1 | Addytywna, nullowalna kolumna `body_markdown` (text) obok `body` (json); brak zmiany typu `body`, brak backfillu | Zero ryzyka dla istniejących wierszy; migracja nie dotyka danych |
| D2 | Format tłumaczenia wyliczamy z danych: `body_markdown` niepuste → markdown, inaczej Tiptap. Bez kolumny `body_format` | Brak trzeciego źródła prawdy i brak migracji backfillującej |
| D3 | Niezmiennik: co najwyżej jedno z `body` / `body_markdown` jest niepuste (oba mogą być puste = pusta treść) | Jednoznaczne wyliczenie formatu |
| D4 | Markdown jest formatem docelowym dla nowych treści; legacy JSON jest edytowany obecnym polem rich text | Zgodne z decyzją 4 i 8 właściciela |
| D5 | Tryb wizualny jest widokiem nad tym samym stringiem markdown; nic nie jest konwertowane w bazie | Brak strat przy przełączaniu trybu |
| D6 | Strażnik round-trip: markdown → JSON → markdown; rozbieżność blokuje tryb wizualny (tylko do odczytu, z powodem) | Tryb wizualny nie może po cichu zgubić treści |
| D7 | Obrazy wyłącznie jako `![alt](media:<id>)`; zwykłe adresy URL obrazów są odrzucane | Zachowuje gwarancję: tylko czyste obrazy z DAM, warianty budowane przy renderze |
| D8 | Sanityzacja przy renderze (`rehype-sanitize`, protokoły linków `http`/`https`/`mailto`), bez `rehype-raw`; serwer waliduje rozmiar i referencje mediów | Markdown nie jest zaufanym HTML-em; parytet z obecną zamkniętą schemą |
| D9 | Serwer nie waliduje linków w markdown; o ich bezpieczeństwie decyduje sanityzacja przy renderze | Jedno miejsce egzekwowania, brak duplikacji reguł |
| D10 | Asystent tłumaczeń dostaje segmenty tekstu z AST markdown, jak dziś dla JSON | Składnia markdown pozostaje nienaruszona przez model |

## Jednostki i odpowiedzialności

| Jednostka | Odpowiedzialność | Interfejs | Zależy od |
|-----------|------------------|-----------|-----------|
| `App\Enums\ContentFormat` | Rozróżnienie formatu treści | `Tiptap`, `Markdown` | — |
| `PageTranslation::contentFormat()`, `ArticleTranslation::contentFormat()` | Format tłumaczenia z danych | `ContentFormat` | D2 |
| `App\Services\Content\MarkdownText` | Operacje na markdown po stronie serwera | `plainText()`, `summary()`, `links()`, `mediaIds()`, `segments()`, `replace()` | league/commonmark (GFM) |
| `App\Rules\MarkdownDocument` | Walidacja markdown przy zapisie | `ValidationRule` | `MarkdownText`, `MediaAssetRepository` |
| `MarkdownContent` (prymityw DS) | Render markdown do HTML w React (klient + SSR) | `markdown`, `media`, `labels` | react-markdown, remark/rehype |
| `ContentBody` (prymityw DS) | Wybór ścieżki renderu po formacie | `bodyHtml`, `bodyMarkdown`, `bodyMedia` | `RichTextContent`, `MarkdownContent` |
| `MarkdownField` (prymityw DS) | Pole edycji z dwoma trybami | `value`, `onChange`, `labels`, `imagePicker` | `TextareaField`, `MarkdownEditor`, `MarkdownContent` |
| `MarkdownEditor` (lazy) | Tiptap nad markdown | jak `RichTextField` | `@tiptap/react`, `@tiptap/markdown` |
| `markdown-guard.ts` | Strażnik round-trip | `canEditVisually(markdown): GuardResult` | `@tiptap/markdown` (bez edytora) |
| `remark-media-image` | `![alt](media:id)` → `img[data-media-id]` bez `src`; obraz z adresem URL jest usuwany | plugin remark | — |
| `MarkdownMediaImage` | `img[data-media-id]` → `<picture>` z mapy `media` | komponent React | `MediaImageData` |

## Model danych

Migracja dodaje `body_markdown` (`text`, nullable) do `page_translations` i `article_translations`.
Nic więcej: brak zmiany typu `body`, brak backfillu, brak `body_format`.

Modele: `body_markdown` w `#[Fillable]`, cast `string`, metoda `contentFormat()`.
Kontrakt formularza: `body` (`array|null`) i `body_markdown` (`string|null`); pusta treść to `null`.

Walidacja wejścia:

- `translations.{locale}.body` — `nullable|array|RichTextDocument` (bez zmian) oraz
  `prohibited`, gdy `body_markdown` jest niepuste.
- `translations.{locale}.body_markdown` — `nullable|string|MarkdownDocument` oraz
  `prohibited`, gdy `body` jest niepuste.

`MarkdownDocument` odrzuca: przekroczenie 200 000 bajtów (`too_large`, jak dla JSON),
nieliczbowe lub nieistniejące `media:<id>`, obrazy wskazujące na asset, który nie jest czystym
obrazem z wariantami (`invalid_image`), oraz składnię obrazu z adresem URL (`invalid_image`).

## Przepływ zapisu

1. Formularz wysyła oba pola tłumaczenia.
2. Reguły walidacji sprawdzają właściwe pole i niezmiennik D3.
3. Akcja Create/Update: `body` przechodzi `RichTextRenderer::sanitize()` jak dziś;
   `body_markdown` jest zapisywany bez modyfikacji treści, z normalizacją końców linii do LF.
4. Audit log redaguje treść, gdy `body` lub `body_markdown` jest `dirty`.

## Przepływ odczytu publicznego

Kontroler publiczny (strony, artykuły) i `ContentPreviewRenderer`:

- format markdown → `bodyMarkdown` (string) + `bodyMedia` (mapa `id => MediaImageData`
  zbudowana z czystych assetów);
- format Tiptap → `bodyHtml` jak dziś.

`ContentBody` renderuje `MarkdownContent`, gdy `bodyMarkdown` jest niepuste, inaczej
`RichTextContent`. Ekrany publiczne i stub generatora używają `ContentBody`, więc zmiana
kontraktu jest w jednym miejscu. Konfiguracja SSR nie wymaga zmian.

Brakujący lub nieczysty asset w `bodyMedia` (np. usunięty po zapisie) → obraz jest pomijany,
bez pustego znacznika; raport jakości zgłasza brakującą referencję.

## Render markdown

Kolejność pluginów (jak na blogu, z korektami):

1. `remark-gfm`, `remark-heading-id`, `remark-media-image`
2. `rehype-slug`, `rehype-normalize-heading-ids`,
   `rehype-autolink-headings({ behavior: 'wrap', properties: { className: 'heading-anchor' } })`
3. `rehype-highlight`
4. `rehype-sanitize` ze schematem bloga (`clobberPrefix: ''`, zachowane `className` / `id`),
   zawężonym o `protocols.href = ['http', 'https', 'mailto']`

Bez `rehype-raw`: surowy HTML w markdown jest ignorowany. `pre` renderuje komponent bloku kodu
z etykietą języka i kopiowaniem do schowka.

Obrazy: `remark-media-image` zamienia `![alt](media:<id>)` na `img[data-media-id]` (bez `src`),
a każdy obraz z adresem URL usuwa — druga linia obrony po walidacji serwerowej. Schemat
sanityzacji dopuszcza `data-media-id` na `img`. `MarkdownContent` przekazuje `img` do
`MarkdownMediaImage`, który buduje `<picture>` z `MediaImageData`; nieznane id → nic nie renderuje.
`bodyMedia` jest tworzone przy renderze, więc podmiana wariantów w DAM działa bez migracji treści. Typografia to osobny token `markdownTypography`
(nagłówki h1–h6, tabele, bloki kodu) — wygląd legacy `richTextTypography` się nie zmienia.

## Edytor w panelu

`MarkdownField`:

- tryb **źródło**: `TextareaField` + podgląd przez `MarkdownContent` (debounce),
- tryb **wizualny**: `MarkdownEditor` — Tiptap ze `StarterKit` (bloki kodu włączone, schemat
  nagłówków h1–h6, pasek narzędzi h2–h4, linki `http`/`https`/`mailto`), rozszerzeniem
  `Markdown` i węzłem obrazu z `parseMarkdown` / `renderMarkdown` dla `media:<id>`,
- domyślny tryb: wizualny, jeśli strażnik round-trip przechodzi; w przeciwnym razie źródło,
- przełączenie trybu nie zmienia danych w bazie,
- strażnik obejmuje konstrukcje spoza schematu wizualnego: tabele GFM, przypisy, surowy HTML,
  linki spoza allowlisty; takie treści renderują się poprawnie, ale edycja wizualna jest zablokowana.

Tłumaczenie z legacy JSON pokazuje obecne pole rich text. `resource-form.tsx` dostaje typ pola
`markdown`; formularze stron i artykułów używają go dla tłumaczeń bez `body`.
Nowe klucze i18n trafiają do `lang/{en,pl,de}` (bramka parytetu).

## Konsumenci serwerowi

| Konsument | Zmiana |
|-----------|--------|
| `ContentQualityReport` | Linki z `MarkdownText::links()` zamiast rekurencji po JSON; „pusta treść” = brak tekstu po konwersji; brakujące referencje mediów jako ostrzeżenie |
| `ContentSnapshots`, `RestoreContentRevision` | Snapshot i przywrócenie obejmują `body` i `body_markdown` |
| `DuplicatePage`, `DuplicateArticle` | Kopiują oba pola |
| `BuildContentExport` | Eksportuje oba pola |
| `DemoMedia` | Zbiera `mediaId` z JSON i `media:` z markdown |
| `SuggestTranslationRequest`, `TranslationSuggestionController`, `TranslationAgent` | Segmenty z AST markdown; limit 10 000 znaków liczony z segmentów; liczba segmentów musi się zgadzać jak dziś |
| `MarkdownText::segments()` / `replace()` | `segments()` zwraca wartości węzłów tekstowych AST w kolejności dokumentu; `replace()` podstawia je w źródłowym markdownzie wyszukiwaniem w przód od kursora. Brak dopasowania (escaping, encje) = błąd, bez częściowego zapisu |
| `PublicPageData`, `PublicArticleData` | Nowe propsy `bodyMarkdown`, `bodyMedia`; fallback meta description z `MarkdownText::summary()` |
| `ContentPreviewRenderer` | Obie ścieżki formatu |
| `use-seo-meta-assist`, `use-translation-assist` | Markdown przekazywany jako tekst, bez konwersji struktury |
| Wyszukiwarka, sitemapa, `llms.txt` | Bez zmian (treści nie indeksują) |

## Generator zasobów

`ResourceField::TYPES` dostaje `markdown`; `ResourceRenderer` generuje: migrację
(`$table->text('body_markdown')->nullable()`), walidację z `MarkdownDocument`, fabrykę,
data class, pole formularza React typu `markdown` oraz publiczne propsy `bodyMarkdown` /
`bodyMedia`. Stub `react.public-show` używa `ContentBody`. Testy generatora dostają fixture
markdown i asercje na nowym kontrakcie.

## Testy i bramki

PHP:

- unit: `MarkdownText` (plaintext, summary, linki, `mediaIds`, segmenty i podmiana),
  `MarkdownDocument` (limity, `media:`, obrazy URL, nieczyste assety), `ContentFormat`;
- feature: zapis i edycja markdown na stronach i artykułach, niezmiennik D3, rewizje, duplikacja,
  eksport, podgląd, raport jakości, asystent tłumaczeń dla markdown, propsy publiczne, audyt.

JS: `MarkdownContent` (sanityzacja, linki spoza allowlisty, obraz z `media`, blok kodu),
`MarkdownField` (tryby, strażnik round-trip, dostępność), `ContentBody`.

Bramki: Pint, PHPStan, `tsc`, `npm run check`, i18n, Pest, `make e2e`, `check:ui-contract`,
`check:budget`. E2E dostaje scenariusz: artykuł w markdown renderowany w SSR bez mismatchy
hydratacji.

## Ryzyka i mitygacje

| Ryzyko | Mitygacja |
|--------|-----------|
| Beta `@tiptap/markdown` | Przypięta wersja w `package.json`; strażnik round-trip; tryb źródła zawsze dostępny; tryb wizualny można wyłączyć flagą bez utraty danych |
| Wzrost bundla publicznego (`rehype-highlight` + `highlight.js`) | Pomiar `check:budget` przed merge; przy przekroczeniu progu: zawężenie języków albo shiki |
| Dwa renderery publiczne | Świadoma decyzja właściciela (brak konwersji legacy w 1.2); konwersja jako osobna faza |
| Markdown jako HTML po stronie serwera | Żadna ścieżka serwerowa nie wstrzykuje markdownu jako HTML; eksport i podgląd przekazują markdown do `MarkdownContent` |
| Rozjazd wariantów obrazów | `bodyMedia` budowane z aktualnych wariantów przy każdym renderze, jak dziś dla JSON |

## Poza zakresem 1.2

- Akcja konwersji legacy JSON → markdown (decyzja właściciela: później).
- Migracja bloga i import postów.
- Tabele, przypisy i surowy HTML w trybie wizualnym.
- Podświetlanie kodu przez shiki.
- Wyszukiwanie po treści.

## Kolejność wdrożenia (szkic dla planu implementacji)

1. Migracja, modele, `ContentFormat`.
2. Serwer: `MarkdownText`, `MarkdownDocument`, akcje, snapshoty, duplikacja, eksport, demo.
3. Render publiczny: `MarkdownContent`, `ContentBody`, data classy, kontrolery, podgląd.
4. Panel: `MarkdownField`, `MarkdownEditor`, strażnik, `resource-form`, formularze, i18n.
5. Asystenci tłumaczeń i SEO, raport jakości.
6. Generator zasobów i jego testy.
7. Dokumentacja: ADR w `docs/foundation/02`, ADR-019 (nowe prymitywy), rejestr komponentów
   `docs/foundation/13`, `docs/panel/README.md`, status w dokumencie 20.
