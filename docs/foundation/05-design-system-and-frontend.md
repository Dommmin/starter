# Design system i frontend

## Cel

Przenosić design z Figmy do spójnego, dostępnego UI bez tworzenia nowego zestawu komponentów w każdym projekcie. Nie dostarczono pliku Figmy ani istniejącego UI; paleta i marka nie są jeszcze ustalone.

## Decyzje i uzasadnienie

### ADR-012: shadcn/Radix jako baza, własne tokeny i prymitywy jako API

Status: kierunek zatwierdzony. React, TypeScript, Inertia, Tailwind i shadcn/ui stanowią bazę zgodną z oficjalnym starterem; Radix dostarcza zachowania złożonych, dostępnych kontrolek. shadcn/Radix nie są publicznym API aplikacji: kod po review trafia do warstwy prymitywów, z której korzystają dopiero komponenty design systemu. Konkretny zestaw wersji i tooling musi zostać przypięty podczas P0-A. [Oficjalny starter](https://laravel.com/framework/docs/13.x/starter-kits).

Komponenty shadcn to kod utrzymywany w aplikacji: aktualizacje upstream wymagają porównania i review, nie samego podbicia npm. Nie instalować pełnego katalogu. Alternatywy: własny HTML/CSS (mniej zależności, większy koszt dostępności złożonych widgetów) lub Filament (szybciej CRUD, drugi stos i mniej swobody Figmy). [Repozytorium shadcn/ui](https://github.com/shadcn-ui/ui).

### ADR-013: jeden system React/Inertia, dwa charaktery wizualne

Status: kierunek zatwierdzony. CSS custom properties są źródłem kolorów, typografii i geometrii; Tailwind mapuje je do użytecznych nazw. React/Inertia obsługuje zarówno panel, jak i publiczny frontend SSR. Obie części współdzielą tokeny, prymitywy, a11y i ikony, lecz frontend jest editorialny/content-first, a panel utility-first i gęstszy. Nie tworzyć niezależnych systemów UI ani nie używać domyślnego wyglądu shadcn jako marki.

## Tokeny

| Grupa       | Plan                                                                                              | Zasada zmiany                                                              |
| ----------- | ------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------- |
| Kolory      | `background`, `surface`, `foreground`, `muted`, `border`, `primary`, `danger`, `success`, `focus` | Parami tło/tekst; marka klienta na poziomie tokenów                        |
| Typografia  | Font body/display, rozmiary, line-height i weight                                                 | Font systemowy P0; zewnętrzny dopiero po sprawdzeniu licencji i hostowania |
| Spacing     | Skala oparta o 4 px: 4/8/12/16/24/32/48/64                                                        | Wyjątki z Figmy jawne, nie przypadkowe arbitralne wartości                 |
| Radius      | sm/md/lg i kontrolowana wartość brand                                                             | Te same role dla formularzy, kart i dialogów                               |
| Shadows     | focus, overlay, raised                                                                            | Nie zastępują kontrastu i obramowania                                      |
| Breakpoints | Startowo 640/768/1024/1280 px                                                                     | Dopasować do zachowania treści, nie tylko makiety desktop                  |
| Motion      | Krótkie przejścia i reduced-motion                                                                | Brak animacji blokującej interakcję                                        |

Light i dark mode są częścią kontraktu P0. Oba motywy definiują ten sam komplet semantycznych tokenów; przełączenie następuje na korzeniu dokumentu, bez ręcznych wariantów `dark:` i warunków motywu w komponentach. Kontrolka wyboru motywu jest osobnym elementem UX; jej brak nie zwalnia z obsługi obu motywów. Zmiana jednego tokena wymaga przeglądu kluczowych stanów i kontrastu. Brand nie zmienia znaczenia danger/success ani zasad focus.

### ADR-029: motywy strony publicznej — 2026-12-08

Status: zaakceptowany przez właściciela (2026-12-08) razem z kolumną `site_settings.theme`. Zastępuje kierunki jako ustawienie instalacji (`APP_DIRECTION`), presety akcentu (`APP_ACCENT`, `site_settings.accent`) i typografii. Projekt: [2026-12-08-themes-design.md](../superpowers/specs/2026-12-08-themes-design.md).

- **Motyw** to klasa `app/Themes/*Theme.php`: tokeny light i dark, kompozycja (`VisualDirection`: `default`, `clinic`, `editorial`, `industrial`, `professional`) i opcjonalny efekt. Dostępne: `studio` (domyślny, jego wartości to bloki `:root`/`.dark` w `app.css`), `ocean`, `purple`, `holiday`.
- **Nowy motyw:** klasa, nazwa i opis w `admin.themes.{slug}` (en/pl/de, w `admin.php` albo w osobnym `lang/{locale}/themes/{slug}.php`), opcjonalnie `resources/css/themes/{slug}.css`. Walidator odrzuca nieznany token i wartość mogącą wyjść poza blok CSS; test `ThemeContrastTest` mierzy AA w obu trybach i musi dostać slug nowego motywu. Motyw z własnym efektem udostępnia jego zmienne CSS na `[data-slot='theme-effects']` (efekt może działać na innym motywie bazowym) i potrzebuje nazwy efektu w `admin.themes.editor.effects.*`.
- **Wybór:** podgląd w sesji administratora → `site_settings.theme` → `APP_THEME` → `studio`. Slug i skrót CSS są częścią wersji assetów Inertia poza panelem, więc otwarte karty strony i konta przeładowują się po zmianie; formularze panelu (`admin/*`) nie.
- **Motyw z panelu** (zgoda właściciela 2026-12-22): wiersz `custom_themes` z różnicami względem motywu z kodu, czytany przez `ThemeCatalogue` jako `StoredTheme`. Dokument bierze z motywu bazowego (`baseSlug()`) atrybut `data-theme`, dekorację, kompozycję i teksty `storefront/{slug}`; wersja assetów zawiera skrót CSS. Rekord, który przestał być poprawny, jest pomijany i raportowany. `APP_THEME` i `app:init` znają tylko motywy z kodu.
- **Układ motywu z panelu** (zgoda właściciela 2026-12-25, projekt: [2026-12-25-theme-layout-design.md](../superpowers/specs/2026-12-25-theme-layout-design.md)): ustawienie `layout` z wartością `VisualDirection`; brak wartości to kompozycja motywu bazowego. Kolejność: motyw bazowy → fonty i zaokrąglenia układu → wybór w edytorze → własny CSS. Motyw z układem ma w `data-theme` własny slug (`Theme::documentSlug()`), więc dekoracje CSS motywu bazowego nie działają; kolory, efekt i teksty `storefront/{slug}` zostają. Arkusz kompozycji dokłada `ThemeCatalogue::stylesheets()`. Starszy kod pomija rekord z tym ustawieniem, a strona wraca do `APP_THEME` albo `studio`.
- **Zakres:** strona publiczna, logowanie i konto. Bloki motywu mają `:where(:not([data-surface='admin']))`; panel zachowuje własne tokeny.
- **Dekoracje** w CSS motywu wskazują wyłącznie `data-slot` prymitywów (`site-header`, `site-footer`, `site-logo-mark`, `page-hero`, `section`, `card`, `button`, `badge`), nigdy klasy Tailwind. Gradient przycisku może iść tylko od koloru tekstu (`--button-shade`).
- **Efekty** (bąbelki, zorza, śnieg, szron, światełka) są w leniwym `ThemeEffects`, tylko w przeglądarce, bez zdarzeń wskaźnika, ukryte dla czytników i przy ograniczonych animacjach.

Kompozycje `clinic`, `editorial`, `industrial` i `professional` są opcją motywu. Warianty ekranów wybiera mapa [compositions.ts](../../resources/js/design-system/compositions.ts), a tokeny i reguły ma plik `resources/css/compositions/{nazwa}.css`, który wskazuje prymitywy przez `data-slot`; importuje go arkusz motywu z kodu, który zwraca tę kompozycję z `layout()`, a dla układu wybranego w panelu ładuje się osobno, dlatego każdy plik kompozycji jest wejściem w `vite.config.ts` (żaden wbudowany motyw startera tego nie robi; `editorial` używa motyw dema `forma` z repozytorium [starter-demos](22-industry-demos.md#osobne-repozytorium-dem)); ich wcześniejsze oceny wizualne są w [rejestrze 13](13-component-registry.md). Nowa kompozycja nadal jest decyzją DS. `clinic` (decyzja właściciela 2026-12-16): miękkie rogi 1rem, cienka ramka karty bez cienia, nagłówki 600, bez własnych fontów; miejsca użycia: gabinet stomatologiczny, weterynaria, fizjoterapia; pierwszym motywem będzie DENTALIS w repozytorium starter-demos.

Fonty własne motywu: pliki WOFF2 i tekst licencji w `resources/fonts/{motyw}/`, deklaracje `@font-face` w `resources/css/themes/{motyw}.css`. Ładuje je tylko strona z tym motywem, a `vite.config.ts` i budżet krytycznego CSS zostają bez zmian. W `vite.config.ts` są wyłącznie kroje wspólne dla wielu motywów, kompozycji albo panelu. Pilnuje tego `ThemeAssetsTest`.

## LLM-safe UI contract

### ADR-019: zamknięte API UI i egzekwowanie kontraktu w CI

Status: **wymaganie użytkownika** co do ograniczeń; poniższy podział plików i API jest proponowaną realizacją. Design system ogranicza zbiór dozwolonych decyzji, zamiast jedynie sugerować styl. Zastępuje wcześniejsze odłożenie dark mode do P1. Nie oznacza zgody na implementację aplikacji w obecnym zadaniu dokumentacyjnym.

### Granica stylowania

Proponowana struktura, jeszcze nieistniejąca:

| Warstwa                                                    | Dozwolone                                                                 | Niedozwolone                                                        |
| ---------------------------------------------------------- | ------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| Definicje tokenów `resources/css/design-system/tokens.css` | Wartości bazowe i mapowanie semantyczne dla light/dark                    | Import surowej palety przez kod aplikacji                           |
| Prymitywy `resources/js/design-system/primitives/**`       | Wewnętrzne klasy, statyczne mapy wariantów, kontrolowane style dynamiczne | Eksport nieograniczonego API stylowania                             |
| Komponenty złożone `design-system/components/**`           | Kompozycja prymitywów i skończone warianty                                | Własne `className`, inline styles lub nowe utilities poza wyjątkiem |
| Ekrany, sekcje i moduły aplikacji                          | Publiczne API design systemu, semantyczne props                           | Bezpośrednie stylowanie i importy implementacji/vendor UI           |

`className`, `class`, `style`, arbitrary Tailwind values/properties/variants i helpery `cn`/`clsx`/`cva` są dozwolone wewnętrznie wyłącznie w warstwie prymitywów albo w dokładnie wskazanym wyjątku. Nazwa katalogu `components/ui` nie daje automatycznie takiego prawa. Kod shadcn/Radix wymagający niskopoziomowego DOM/stylowania adaptować do jawnie zarejestrowanych prymitywów; ekrany importują wyłącznie publiczny punkt wejścia. Nie przenosić całej strony do katalogu prymitywów, aby ominąć reguły.

Wartości kolorów i techniczne nazwy palety (np. `slate-700`, `blue-500`, hex/rgb/oklch) występują wyłącznie w definicjach tokenów lub źródłowych assetach brandu. Nawet prymitywy używają semantycznych odwołań: `surface`, `text-primary`, `text-muted`, `border-default`, `action-primary`, `on-action-primary`, `status-danger`, `focus-ring`. Brand asset nie może być furtką do inline SVG kolorującego UI; ikony używają `currentColor`. Skan rozpoznaje kontekst wartości stylu, nie zabrania słowa „blue” w treści klienta.

Nie dopuszczać surowego CSS/CSS modules/CSS-in-JS, tagów `<style>`, `setAttribute('style', ...)`, `element.style` ani dynamicznego dopisywania klas w kodzie aplikacyjnym. Bezpośrednie importy bibliotek omijających API DS i deep imports blokować. Arbitrary values w prymitywach muszą mieć powód (np. geometria pozycjonowania); powtarzalna decyzja powinna stać się tokenem. Nie interpolować wejścia użytkownika do klas ani CSS.

### Typowane prymitywy P0

Nie tworzyć uniwersalnego `Box` przyjmującego dowolny CSS. Minimalne publiczne API, do doprecyzowania przy pierwszych ekranach:

| Prymityw    | Skończone props                                                   | Znaczenie                                                   |
| ----------- | ----------------------------------------------------------------- | ----------------------------------------------------------- |
| `Stack`     | gap: `tight/default/relaxed`; align: `start/center/stretch`       | Pionowy rytm elementów                                      |
| `Inline`    | gap: jak Stack; align: `start/center`; wrap: boolean              | Wiersz akcji lub metadanych                                 |
| `Container` | width: `reading/content/wide`; padding: `page/none`               | Szerokość treści i margines strony                          |
| `Grid`      | layout: `single/split/cards`                                      | Zatwierdzone układy, z responsywnością wewnątrz prymitywu   |
| `Surface`   | tone: `default/subtle/raised`; padding: `compact/default/relaxed` | Powierzchnia wraz z właściwym tekstem i obramowaniem        |
| `Text`      | variant: `body/label/caption`; tone: `default/muted/danger`       | Typografia treści; domyślnie semantyczny element            |
| `Heading`   | level: 1–6; variant: `page/section/subsection`                    | Hierarchia HTML oddzielona od zatwierdzonej skali wizualnej |

Przykład zamierzonego użycia: `Stack gap="relaxed"` + `Heading level={1} variant="page"` + `Text tone="muted"`. `gap={17}`, `tone="blue"`, `className="..."` i `style={{...}}` są błędami kontraktu. Nowy preset responsive też jest wariantem wymagającym uzasadnienia, a nie dowolnym obiektem media query z ekranu.

Publiczne TS props: zamknięte union types, brak index signature oraz `className?: never`, `style?: never`; zamiast dziedziczyć wszystkie HTML props, jawna lista potrzebnych atrybutów semantycznych, zdarzeń i a11y. Brak publicznego `asChild`/dowolnego `as`, `slotProps`, `css`, `sx` czy passthrough do stylowania. Dodawać wyłącznie ograniczone semantyczne `as`, jeśli konkretny komponent tego potrzebuje. Typy nie są sandboxem: `any`, spread i przekazanie props z innego obiektu wymagają dodatkowej kontroli AST; na granicy prymitywu nie forwardować nieznanych props do DOM.

SSR renderuje te same komponenty React; TypeScript nie zastępuje kontroli runtime ani sanitizacji rich textu. Style automatycznie dodawane przez zatwierdzony adapter biblioteki pozycjonowania pozostają odpowiedzialnością prymitywu i muszą być opisane w jego kontrakcie.

### Light/dark bez decyzji na poziomie ekranu

Każdy token semantyczny ma wartość w obu motywach; komponent nie zna motywu, nie używa `dark:` i nie wybiera koloru warunkiem `isDark`. Dopuszczone jest sterowanie korzeniem przez pojedynczy provider/bootstrap motywu, z jasno ograniczonym zakresem. Prymitywy też nie mają ręcznych wariantów kolorów light/dark. Pary surface/foreground oraz action/on-action sprawdzane w obu motywach, także hover, disabled, error i focus. Systemowa preferencja daje domyślny motyw; ewentualny zapis preferencji i inicjalizacja muszą być zgodne z CSP oraz nie powodować błysku niewłaściwego motywu/hydration mismatch.

### Rozszerzenie i wyjątek

Nowy token lub wariant wymaga rekordu w dokumentacji DS: ID, decyzja designowa, dlaczego obecny zestaw nie wystarcza, alternatywy, co najmniej dwa konkretne miejsca planowanego ponownego użycia, kontrakt light/dark/responsive/a11y, właściciel i akceptacja człowieka przed implementacją. „Może kiedyś się przyda” nie jest uzasadnieniem. Jednorazowego przypadku nie promować automatycznie do globalnego tokena; przedstawić go jako kandydat do wyjątku. Zasady dotyczą też początkowych tokenów: wykazać użycie np. w loginie i formularzu strony, nie zatwierdzać całej skali na zapas.

Proponowany rejestr maszynowy `design-system.exceptions.json` powstanie podczas implementacji. Wpis: unikalne ID, reguła, dokładny plik i symbol/atrybut (opcjonalnie fingerprint AST), powód biznesowy/designowy, alternatywy, zakres odstępstwa, owner, link do review człowieka, termin wygaśnięcia i zadanie usunięcia. Marker `DS-EXC-...` przy miejscu użycia musi odpowiadać wpisowi. Zakaz wildcardów katalogowych, globalnego `eslint-disable` i wiecznych wyjątków. Wpis nie nadaje zgody sam sobie: review egzekwuje chroniony workflow i właściciel DS. Zmiana fragmentu objętego fingerprintem wymaga ponownego przeglądu. CI wykrywa wpisy wygasłe, nieużyte i rozszerzony zakres.

### Proponowane reguły ESLint/Oxlint

Nazwy `ds/*` poniżej są specyfikacją **lokalnych reguł do napisania**, nie nazwami istniejącej paczki. Jedno źródło manifestu tokenów, API prymitywów i wyjątków dla wszystkich kontroli.

| Reguła                         | Wykrywa / wymusza                                                                                                                                                                  |
| ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ds/no-style-escape`           | Poza prymitywami: JSX `className`/`style`, odpowiedniki helperów, modyfikację stylu/classList i style injection; nieanalizowalny spread odrzuca lub wymaga jawnego mapowania props |
| `ds/semantic-tokens-only`      | Surowe kolory/techniczne nazwy w kontekście stylowania; tokeny spoza manifestu, także w prymitywach                                                                                |
| `ds/no-arbitrary-utilities`    | Arbitrary values/properties/variants poza prymitywami/wyjątkiem; dynamiczne składanie klas poza zamkniętą mapą                                                                     |
| `ds/public-api-only`           | Deep imports prymitywów/vendorów, re-export obejścia, CSS imports poza dozwoloną warstwą; kontrola aliasów i ścieżek względnych                                                    |
| `ds/closed-props`              | Eksport nieograniczonych style props, index signature, niekontrolowany passthrough i rozszerzenie wszystkich HTML props w API DS; uzupełniona testami typów                        |
| `ds/no-component-theme-branch` | `dark:` w mapach klas, odczyt motywu poza providerem i ręczne przełączanie kolorów w komponentach                                                                                  |
| `ds/require-design-record`     | Nowy token/wariant publiczny bez powiązanego rekordu decyzji; sens i wielokrotne użycie ocenia człowiek                                                                            |
| `ds/valid-exception`           | Brak, mismatch, expiry lub osierocony wpis rejestru; nieautoryzowane wyłączenie reguły                                                                                             |

P0 rekomendacja: ESLint jako referencyjny runner lokalnego kontraktu, z testami RuleTester i własnymi regułami AST; `no-restricted-imports`/`no-restricted-syntax` mogą stanowić pierwszą warstwę, ale same nie wykrywają spreadów i aliasów. Brak automatycznego autofix wybierającego wariant designu. [ESLint custom rules](https://eslint.org/docs/latest/extend/custom-rules).

Oxlint może uruchamiać JS plugins przez `jsPlugins`; według odczytanej dokumentacji ta funkcja jest alpha, a własne reguły wymagające type-awareness i custom parsers nie są obsługiwane. Dlatego nie deklarować pełnej zamienności: Oxlint dla pokrytych reguł, ESLint dla pozostałych; żadna bramka nie może zniknąć przy migracji. Przejście całości na Oxlint dopiero po identycznych wynikach zestawu fixtures, wraz z testami CSS i SSR poza runnerem JS. [Oxlint JS plugins](https://oxc.rs/docs/guide/usage/linter/js-plugins.html).

P0 nie musi utrzymywać dwóch ogólnych linterów. Jeśli upstream narzuca Oxlint, ESLint wykonuje wyłącznie brakujące kontrole DS, z rozłącznym zakresem pozostałych reguł. CSS i SSR wymagają osobnych testów kwalifikowanych przy implementacji; sam regex lub ESLint TSX nie stanowi pełnej ochrony renderowania.

### CI jako warunek użycia startera

Szczegółowy zestaw przypadków opisuje [strategia testów](03-testing-and-quality.md). Required check `ui-contract` (proponowana nazwa) obejmuje całe źródła React/TSX/CSS, nie tylko zmienione linie: lint AST, typy publicznego API, skan CSS, rejestr tokenów i wyjątków. Zero naruszeń poza ważnymi, zatwierdzonymi wyjątkami. Brak parsera, nieznany plik lub wyłączona reguła daje błąd, nie ciche pominięcie. Lista plików w zaufanej warstwie i zmiany zakresu lint wymagają review właściciela DS.

To kontrakt inżynierski, nie zabezpieczenie przed dowolnym złośliwym JS. Zakaz nieanalizowalnych konstrukcji, zamknięte props, przegląd dependencies oraz kontrola zmian konfiguracji uzupełniają linter. W P0 wdrożyć go dla małego zestawu realnie używanych prymitywów, zamiast projektować własny język UI.

### Prymitywy komentarzy — 2026-12-08

Status: zrealizowane w fazie 1.3 ([20 — moduły startera](20-starter-modules-and-blog-migration.md)), zakres z zaakceptowanego [projektu](../superpowers/specs/2026-12-08-comments-module-design.md); czeka na przegląd właściciela DS. Publiczne API to `CommentSection`; bez nowych tokenów i wariantów.

### Prymitywy markdown — 2026-12-08

Status: zrealizowane w fazie 1.2 ([20 — moduły startera](20-starter-modules-and-blog-migration.md)); czeka na przegląd właściciela DS. Prymitywy są zamkniętymi API zgodnie z ADR-019: `className?: never`, `style?: never`, brak hex i `dark:`, typografia treści przez tokeny. Bramka `ui-contract` obejmuje je razem z ekranami (PASS).

| Prymityw                                                                | Rola                                                                                                                                                  | Użycia                                                        |
| ----------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| `MarkdownContent`                                                       | Renderuje markdown na serwerze i kliencie tym samym potokiem; surowy HTML ignorowany, linki tylko http(s)/mailto, obrazy wyłącznie z mapy DAM           | `ContentBody`, podgląd w `MarkdownField`                      |
| `ContentBody`                                                           | Jedyne miejsce wyboru formatu publicznego: markdown albo Tiptap JSON                                                                                 | `pages/show`, `articles/show`, wygenerowane ekrany publiczne  |
| `MarkdownField` | Pole formularza: pasek narzędzi, źródło markdown i podgląd obok; widoki i pełny ekran przełączane przyciskami z `aria-pressed` | formularze stron i artykułów, `ResourceForm` (typ `markdown`) |
| `MarkdownMediaImage`, `MarkdownCodeBlock` | Wewnętrzne elementy `MarkdownContent` | — |

Węzeł obrazu DAM i fabryka rozszerzeń Tiptap mieszkają w `resources/js/lib/tiptap`, a allowlista linków i logika składni markdown w `resources/js/lib/markdown`. Katalog `resources/js/lib/**` nie jest objęty bramką `ui-contract`; obejmują ją prymitywy i ekrany.

## Komponenty P0 i warianty

Rozszerzenie wymagań 2026-09-10: [11 — katalog komponentów](11-component-catalog.md) obejmuje docelowe odpowiedniki rodzin funkcji Filament, dodatki marketplace, typowe elementy aplikacji i gotowe kompozycje frontendowe, również płatne. Poniższy zestaw P0 pozostaje pierwszym podzbiorem do implementacji; pełna lista jest backlogiem etapów P0/P1/P2. Źródła zewnętrzne wymagają kwalifikacji i adaptacji do tego kontraktu.

Button: primary/secondary/destructive/link, rozmiar, pending/disabled; Input/Textarea/Label/FieldError; checkbox; alert; badge statusu; confirm dialog; toast jako pomocniczy feedback; tabela i paginator; page header; admin shell i public layout. Warianty muszą odpowiadać intencji użytkownika, nie konkretnej stronie.

Jedna rodzina ikon Lucide; import pojedynczych ikon, aria-hidden dla dekoracji, accessible name na przycisku ikonowym. Licencja i upstream są w [Lucide](https://github.com/lucide-icons/lucide). Toast nie może być jedynym miejscem błędu formularza. Dialog ma nazwę, focus trap, zamknięcie Escape, powrót focus i potwierdzenie akcji destrukcyjnej. Tabela semantyczna; filtr i sort w URL; paginacja serwerowa i czytelny stan bez wyników. W P0 prosta tabela wystarcza, biblioteka zaawansowanych tabel tylko przy konkretnej potrzebie.

P0 obejmuje Tiptap w panelu, z zamkniętym schema: nagłówki, akapity, listy, linki, cytat, code inline, podstawowe formatowanie i obrazy wybierane wyłącznie z DAM. P1: date picker, combobox, uploady użytkowników, filtry zaawansowane i dashboard tylko z realnymi metrykami biznesowymi. Nie wyświetlać fikcyjnych KPI.

## Formularze i stany

### Szybkie CRUD-y, wspólne formularze i tabele — 2026-09-10

Wymaganie użytkownika: przyspieszyć tworzenie CRUD-ów i zapewnić powtarzalne formularze z walidacją podczas edycji oraz tabele z filtrowaniem i sortowaniem, z wygodą pracy inspirowaną Filamentem, w istniejącym stosie Inertia + React. Poniższy zakres jest propozycją realizacji; nie oznacza gotowej implementacji ani wyboru nowych zależności.

Rekomendowany kierunek: wspólne komponenty i wzorcowy CRUD, następnie generator kodu oparty na sprawdzonym wzorcu. Same kopiowane szablony są prostsze na start, lecz rozchodzą się przy poprawkach. Pełny deklaratywny silnik zasobów daje więcej konfiguracji wspólnej, ale wymaga utrzymania osobnego frameworka; pozostaje poza pierwszym etapem.

| Obszar | Proponowany kontrakt |
| --- | --- |
| Formularze | Wspólne pole z etykietą, opisem i błędem, sekcje formularza oraz akcje zapisu/anulowania. Współdzielenie pól create/edit, pending, obsługa błędów serwera, zachowanie bezpiecznych danych po błędzie i ostrzeżenie o niezapisanych zmianach tam, gdzie grozi ich utrata. |
| Walidacja podczas edycji | Szybki feedback prostych ograniczeń w przeglądarce; reguły biznesowe pozostają po stronie Laravel. Do oceny mechanizm walidacji serwerowej przed zapisem, korzystający z tych samych reguł co zapis. Walidacja po opuszczeniu pola lub z debounce, bez mutacji danych; starsza odpowiedź nie może nadpisać wyniku dla nowszej wartości. Niedostępność walidacji nie oznacza poprawności danych; zapis zawsze waliduje ponownie. |
| Tabela wielokrotnego użycia | Typowane definicje kolumn, formatowanie komórek, akcje wiersza, wyszukiwanie z debounce, proste filtry, sortowanie i paginacja serwerowa. Stan w URL, odtwarzany po odświeżeniu oraz Wstecz/Dalej; zmiana filtra resetuje stronę. Rozróżnienie pustej listy, braku wyników, ładowania i błędu. |
| Kontrakt listy | Wspólny format danych, metadanych paginacji i aktywnych filtrów. Backend dopuszcza jawnie określone filtry, kolumny i kierunki sortowania, ogranicza rozmiar strony oraz stosuje stabilne sortowanie z rozstrzygnięciem remisów. Operacje dotyczą całego zbioru dostępnego użytkownikowi, nie tylko bieżącej strony w przeglądarce. |
| Generator CRUD | Generuje pliki do review: listę/create/edit, kontroler, walidację, podłączenie policies, trasy/Wayfinder i testy zachowania; model, migracja i factory tylko w jawnym zakresie. Jawne pola zamiast automatycznego udostępniania wszystkich kolumn bazy. Dry-run, lista plików i odmowa nadpisania istniejącego kodu. Bez automatycznego uruchamiania migracji; reguły dostępu wymagają jawnego ustalenia. |
| Dalsze automatyzacje | Spójne komunikaty sukcesu/błędu i potwierdzenia usuwania, fabryki danych testowych, generowanie tras i kontrola zgodności typów w obecnych kontrolach jakości. Widoczność kolumn, zaznaczanie rekordów, akcje zbiorcze i zapisane widoki dopiero po konkretnej potrzebie. |

Komponenty korzystają z zamkniętego API design systemu, light/dark oraz wspólnych zasad dostępności. Konfiguracja kolumn i pól nie otwiera furtki dla dowolnego stylowania. Ukrycie akcji w UI nie zastępuje autoryzacji backendu. Biblioteki formularzy/tabel oraz mechanizm współdzielenia walidacji wybrać dopiero po sprawdzeniu zgodności z przypiętymi wersjami i zatwierdzeniu zależności.

Kolejność i kryteria odbioru: [roadmapa — usprawnienia CRUD](08-implementation-roadmap.md#usprawnienia-crud--wymaganie-2026-09-10).

Inertia form helpers dla własnego panelu. Backend ma ostatnie słowo o walidacji; UI może dawać szybszy feedback, ale nie posiada osobnej logiki uprawnień. Po submit pending i blokada powtórnego kliknięcia; backend nadal gwarantuje idempotencję. Po 422 focus na pierwszym błędzie/podsumowaniu, pole z aria-describedby, zachowane dane z wyjątkiem haseł i sekretów. Używać właściwego autocomplete i inputmode.

Każdy ekran ma: initial loading (skeleton tylko jeśli pomaga), empty (wyjaśnienie i dozwolona akcja), error (co się stało i retry), success i partial failure dla procesów asynchronicznych. W utracie sesji informacja o ponownym logowaniu; nie obiecywać zapisu, gdy kolejka nadal pracuje. Unsaved changes guard tylko tam, gdzie realnie grozi utrata pracy.

## Tłumaczenia całego interfejsu — P0

Wymaganie od pierwszego ekranu, także przy jednym aktywnym języku. Wszystkie komunikaty użytkowe korzystają z katalogów tłumaczeń: teksty stron i panelu, menu, przyciski, formularze, etykiety i nazwy pól w walidacji, placeholdery, podpowiedzi, tooltipy, toasty, modale i potwierdzenia, tabele i paginacja, empty/loading/success/error, błędy sieci i strony błędów, auth oraz wiadomości e-mail i powiadomienia. Obejmuje teksty dostępności (`aria-label`, komunikaty czytnika), alternatywne opisy obrazów oraz domyślne teksty kontrolek bibliotek. Treści redakcyjne mają osobne wersje językowe według [01](01-architecture-and-modularity.md#wielojęzyczność-i-adresy-url--p0).

Stabilne klucze grupowane funkcjonalnie, kontrola zgodności kluczy backend/frontend i aktywnych języków. Parametry i liczby mnogie zamiast sklejania fragmentów zdań; tłumaczenia nie wykonują dowolnego HTML. Kody błędów pozostają stabilne i niezależne od języka, komunikaty są lokalizowane. Walidacja podczas edycji i po zapisie korzysta z tego samego locale i nazw pól. Generator CRUD musi od początku emitować klucze tłumaczeń zamiast tekstów wpisanych w komponentach.

Brak klucza interfejsu: kontrolowany fallback do domyślnego katalogu danej części aplikacji (w panelu zawsze EN, publicznie według konfiguracji klienta) i diagnostyka; nigdy surowy klucz dla użytkownika. Fallback służy odporności na błąd, nie zastępuje kompletności tłumaczeń wymaganej do wydania. Nowy aktywny język wymaga pełnych katalogów i odbioru komunikatów, w tym stanów błędów. Nazwy własne i treści użytkowników nie są automatycznie tłumaczone.

Przełącznik używa nazw własnych języków, np. Polski, English, Deutsch, bez flag jako jedynej identyfikacji. Publicznie zmienia adres właściwej wersji strony; lista pokazuje tylko dostępne wersje, bez obowiązkowego PL. W panelu adres pozostaje stały, np. `/admin`, językiem domyślnym jest zawsze EN, a wybór zapisuje się w profilu użytkownika lub przed logowaniem w sesji zgodnie z kontraktem 01. Języki panelu są niezależne od publicznych; preferencja UI nie zmienia języka edytowanego rekordu. Układ toleruje dłuższe tłumaczenia bez ucinania akcji i nakładania etykiet; przed aktywacją języka RTL sprawdzić kierunek, układ i kontrolki. SSR i przeglądarka inicjalizują identyczne locale i katalog, bez błysku innego języka.

Integracja i18n — decyzja 2026-10-01 (zastępuje 2026-09-11): mały własny translator `resources/js/i18n/translator.ts` zamiast `i18next` + `react-i18next` (koszt bundla, [rejestr](07-package-decision-record.md#decyzja-i18n--2026-10-01-własny-translator-zamiast-i18next)). Locale i zasoby przychodzą z Laravel przez Inertia; provider ma instancję izolowaną dla renderowania SSR. Usuwamy globalne `t`/`activeTranslator`, zachowujemy jawne przekazywanie translatora poza React, typowanie kluczy oraz jedno źródło autorskie wspólnych komunikatów. Migracja obejmuje format parametrów i liczby mnogiej; nie dodajemy niezależnego wykrywania języka w przeglądarce. [Szczegóły i kryteria odbioru](12-i18n-implementation-plan.md#6-routing-i-utrzymywalne-i18n--ustalenia-2026-09-11).

## Responsywność i dostępność

Każdy tworzony lub modyfikowany layout — publiczny, panelu i ekranów uwierzytelniania — musi od początku być dostosowany do RWD (mobile-first), także bez makiety mobilnej. Korzystać z zatwierdzonych responsywnych wariantów design systemu. Przed odbiorem sprawdzić mobile od 360 px, tablet, desktop i szerokości pośrednie: czytelność treści, dostępność nawigacji i akcji oraz brak nakładania elementów, ucinania treści i poziomego przewijania całej strony. Szerokie tabele mogą mieć kontrolowany scroll we własnym kontenerze. RWD jest obowiązkowym kryterium odbioru każdego layoutu, nie późniejszym ulepszeniem.

Cel jakości: WCAG 2.2 AA. To cel weryfikacji, nie deklaracja zgodności prawnej. P0: semantyczne nagłówki i landmarki, skip link, label, focus widoczny, klawiatura, kontrast tekstu, obsługa zoom/reflow, komunikaty błędów i statusów. Sprawdzić mobile 360 px, tablet, desktop i zoom 200%/400%; dla tabel dopuścić kontrolowany scroll z czytelnym kontekstem. Preferować cele dotykowe 44×44 px, oceniając też kryteria minimum WCAG. [WCAG 2.2](https://www.w3.org/TR/WCAG22/).

Automat axe na publicznej stronie, loginie i formularzu panelu; ręcznie tab order, dialog, błędy, czytnik ekranu w jednym krytycznym procesie. Nie uznawać wyniku Lighthouse za pełny audyt dostępności.

### Wymagania prawne UE i preferencje użytkownika — ustalenia 2026-11-25

Europejski Akt o Dostępności (dyrektywa 2019/882, w PL ustawa z 26.04.2024, stosowana od 28.06.2025) obejmuje m.in. e-commerce, bankowość, transport i e-booki; usługodawca-mikroprzedsiębiorca (<10 osób i ≤2 mln EUR) jest zwolniony. Sektor publiczny podlega ustawie o dostępności cyfrowej z 2019 r. i musi publikować deklarację dostępności. Normą odniesienia jest EN 301 549 (WCAG 2.1 AA), więc nasz cel 2.2 AA ją pokrywa. Kwalifikację konkretnego klienta rozstrzyga człowiek w runbooku nowego klienta, nie agent.

Prawo nie wymaga widgetu ani przycisku „kontrast / większa czcionka”. Wymaga, aby strona działała z ustawieniami przeglądarki i systemu. Nie instalujemy nakładek typu overlay (skrypty firm trzecich). Nie zapewniają zgodności, kolidują z czytnikami ekranu i dokładają JS. Kontrakt fundamentu:

- **Rozmiar tekstu:** zoom 200%/400% oraz zmiana domyślnej czcionki przeglądarki. Publiczne typografie w `rem`. Skala panelu w `px` (`--admin-text-base`) do przeglądu. Breakpointy Tailwind nie przesuwają się przy powiększeniu tekstu (w przeciwieństwie do zoomu), więc ekrany sprawdzać także z „Bardzo dużym” tekstem.
- **Kontrast:** tokeny spełniają AA w light i dark. `forced-colors: active` (tryb wysokiego kontrastu Windows) zachowuje focus, obramowania pól i ikony stanu. `prefers-contrast: more` wzmacnia obramowania i `--text-subtle` na poziomie tokenów.
- **Ruch:** `prefers-reduced-motion` lub preferencja użytkownika skraca globalnie animacje i przejścia w `app.css`. Animacje sterowane z JS sprawdzają `prefersReducedMotion()` z `resources/js/lib/reduced-motion.ts`.
- **Motyw:** istniejący `ThemeSwitcher` (jasny/ciemny/systemowy).
- **Informacja o dostępności:** strona „Dostępność” w stopce z szablonem deklaracji: stan zgodności, znane ograniczenia, data przeglądu, kontakt i procedura zgłoszeń. Treść i dane kontaktowe uzupełnia klient. Szablon nie jest deklaracją zgodności prawnej.
- **Panel preferencji** (zaakceptowany przez właściciela 2026-11-25): `AccessibilitySwitcher` w `HeaderUtility` i menu mobilnym otwiera leniwie ładowany dialog. Opcje: rozmiar tekstu (standardowy/duży/bardzo duży), podwyższony kontrast, ograniczenie animacji, podkreślenie linków. Działają od razu i zapisują się w `localStorage` (`a11y-preferences`). Na `<html>` trafiają atrybuty `data-text-size`, `data-contrast`, `data-motion`, `data-links`. Skrypt inline w `app.blade.php` ustawia je przed pierwszym renderem. Bez cookies i bez danych na serwerze, więc zgoda nie jest potrzebna. Panel obejmuje powierzchnię publiczną; panel admina zachowuje swoją skalę `px`.
- **Szablon deklaracji:** `LegalPageSeeder` tworzy szkic strony PL/EN/DE (`LegalPages::ACCESSIBILITY_SLUGS`). Checklista uruchomienia go nie wymaga, bo o objęciu EAA decyduje klient.

## Proces Figmy i ponownego użycia

1. Ustalić właściwy plik, wersję, ekrany, warianty, fonty i prawa do assetów; brak projektu oznacza pytania, nie wymyślanie brandu.
2. Zinwentaryzować istniejące tokeny i komponenty przed napisaniem nowego. Agent wyszukuje nazwę, funkcję i podobny wzorzec.
3. Zmapować Figma variables/styles na tokeny. Rozbieżności między makietą a dostępnością przedstawić projektantowi z propozycją korekty.
4. Najpierw użyć istniejącego komponentu. Jeśli nie wystarcza, przed implementacją przedstawić rozszerzenie systemu: brakującą decyzję designową, alternatywy i miejsca ponownego użycia. Dopiero po akceptacji właściciela design systemu implementować wariant lub nowy komponent; nie robić lokalnego obejścia. W PR wskazać, co sprawdzono.
5. Odtworzyć strukturę i zachowanie, uzupełnić brakujące loading/error/empty/mobile; nie kopiować absolutnych pozycji z makiety jako architektury strony.
6. Porównać screenshoty w uzgodnionych viewportach i przejść klawiaturą. Człowiek akceptuje wygląd i ewentualne nowe baseline.

P0 katalog komponentów jako prosta strona demonstracyjna tylko local/staging lub dokumentacja z przykładami. Osobny Storybook opcjonalny, gdy liczba komponentów i review designu uzasadnią utrzymanie kolejnego builda.

## Website Kit i wydajność

P0 public layout SSR, hero, sekcja treści, CTA, kontakt, footer oraz lista i widok artykułu/aktualności — tylko elementy użyte na stronie pilotażowej. P1 FAQ, lista usług, testimonials i powtarzalne sekcje ze zdefiniowanym schematem; żadnego uniwersalnego JSON page buildera.

Budżety robocze: publiczna strona według zapadki z `bundle-budget.json` (limit łącznego gzip JS obniżany tylko po realnym zmniejszeniu; cel ≤100 KB porzucony decyzją właściciela 2026-09-30 jako nierealny przy React, Inertia i Radix), panel ≤250 KB początkowego JS, obrazy w formatach/wymiarach dopasowanych do wyświetlania, wymiary rezerwujące layout. LCP ≤2,5 s, INP ≤200 ms, CLS ≤0,1 jako cele pomiaru terenowego p75 według [Web Vitals](https://web.dev/articles/vitals); w P0 użyć testu laboratoryjnego jako przybliżenia, INP potwierdzić po ruchu. Przekroczenie budżetu wymaga uzasadnienia i review. Nginx cache'uje hashowane assety Vite jako immutable; HTML SSR i odpowiedzi Inertia nie są współdzielone domyślnie. Redis cache'uje tylko bezpieczne odczyty publiczne z invalidacją po publikacji. Prefetch Inertia jest ograniczony do prawdopodobnych, tanich nawigacji GET i krótkiego TTL, nigdy do mutacji, formularzy i dużych list. Analityka nie ładuje się przed rozstrzygnięciem zasad zgód; nie wysyła pól formularza ani parametrów URL z PII.

## Ryzyka

Zbyt szeroki design system opóźnia klienta; szablony bez review stają się generyczne. Kopiowanie shadcn przenosi utrzymanie na zespół. Rozbieżność typów props/DTO i błędy fokusowania mogą zostać niewykryte przez typecheck. Budżet wydajności trzeba przetestować na docelowej stronie i urządzeniu.

## Checklista

- [ ] Komponent używa wyłącznie publicznego API DS; `ui-contract` przechodzi dla TSX/CSS, a SSR ma test HTML/meta.
- [ ] Nowe tokeny/warianty mają decyzję designową, miejsca ponownego użycia i akceptację przed implementacją.
- [ ] Light/dark działają przez pełne mapy tokenów; brak ręcznych wariantów motywu.
- [ ] Wyjątki mają ograniczony zakres, ownera, approval i datę wygaśnięcia.
- [ ] Loading, empty, error, pending i sukces są opisane/testowane.
- [ ] Formularz i dialog działają z klawiaturą i czytnikiem.
- [ ] Publiczny HTML ma treść bez JS i poprawne meta.
- [ ] Viewporty, kontrast i budżety sprawdzone; baseline zaakceptował człowiek.
- [ ] Fonty/ikony/zdjęcia mają potwierdzone prawa użycia.

## Otwarte pytania

Czy jest referencyjna Figma i kto zatwierdza design? Jaka marka, paleta i typografia mają nadać frontendowi editorialny charakter? Jakie przeglądarki i urządzenia wspierać? Kto zatwierdza rozszerzenia i wyjątki design systemu? Czy potrzebna jest kontrolka wyboru motywu? Obsługa light/dark i pełne i18n są już wymaganiami P0. Jakie języki klient uruchamia, który jest domyślny i kto odbiera tłumaczenia? Jaka analityka jest potrzebna i kto zatwierdza jej przetwarzanie danych?
