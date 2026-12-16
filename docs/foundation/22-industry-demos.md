# 22 — Dema branżowe: architektura i plan

Stan na 2026-12-15, `develop` @ 48eb1301. Status: **zaakceptowane przez właściciela 2026-12-15**, do wdrożenia. Ustalenia pochodzą z odczytu kodu i pomiaru istniejącego lokalnego buildu. Testów, nowego buildu, Dockera ani przeglądarki nie uruchamiano; skutki opisuje sekcja „Niesprawdzone”. Brief pierwszego dema: [23 — FORMA](23-forma-brief.md) (przeniesiony do `starter-demos`). Wcześniejszy fundament: [21](21-industry-profiles-technical-plan.md).

## Osobne repozytorium dem

Zmiana 2026-12-16 (decyzja właściciela). Zestawy branżowe mieszkają w prywatnym repozytorium `starter-demos`, a w starterze zostaje tylko zestaw `neutral`, `DemoSetSeeder`, `RichText` i kompozycje. Powód: każdy projekt klienta powstaje z kopii startera i nie powinien dostawać motywów, fontów i treści dem.

- Jedno demo to `demos/<zestaw>/` z plikami pod ścieżkami jak w starterze. `scripts/assemble.sh` dokłada je do czystego startera z commitu zapisanego w `STARTER_REF` i przerywa, gdy plik o tej ścieżce już istnieje.
- Nowy układ strony, prymityw lub pole danych trafia do startera zwykłym PR-em, nigdy do `starter-demos`.
- Zdjęcia są w Git tamtego repozytorium (zmienia decyzję „poza Git”: historia nie obciąża już projektów klientów), rejestr `licences.csv` obok nich.
- Brief i instrukcja „nowe demo krok po kroku” są w `starter-demos`. CI tamtego repozytorium uruchamia kontrole startera na złożonym drzewie, także co tydzień na aktualnym `develop`.
- Kompozycji Editorial nie używa żaden motyw startera, więc jej wygląd sprawdza głównie CI dem; w starterze zostają testy z motywem testowym.
- Projekt klienta: kopiowanie samego motywu według [runbooka](16-new-client-runbook.md).

Poniższe ustalenia i lista PR-ów opisują stan sprzed tej zmiany.

## Wniosek

Demo to zestaw danych, motyw i katalog zdjęć na wspólnej aplikacji. Nowa kompozycja jest potrzebna tylko wtedy, gdy nie pasuje żadna z czterech istniejących. FORMA jej nie potrzebuje: używa kompozycji Editorial, której nie ma dziś żaden wbudowany motyw.

Dwa usprawnienia warto zrobić przed FORMĄ: zebrać kompozycje w jednym miejscu (PR 2) i dać zestawom wspólną bazę (PR 3). Po nich demo nr 2 to 5 nowych plików (plus fonty) i 5 dopisanych, bez edycji ekranów, prymitywów, buildu i plików testów.

## Ustalenia

| Obszar | Stan | Luka | Dowód |
| --- | --- | --- | --- |
| Kompozycje | 4 przypadki; wszystkie 5 motywów używa domyślnej | Nowa kompozycja to dziś do 7 ekranów, do 7 prymitywów, enum, `app.css`, 2 ręczne typy i testy | `app/Enums/VisualDirection.php`, `app/Themes/Theme.php:48`, warunki: `home-sections.tsx:249,628,639`, `quote-cta.tsx:22,30,36`, `projects/index.tsx:32,69,90`, `projects/show.tsx:48,94,163`, `services/index.tsx:33,63,72,83,106`, `services/show.tsx:41,87`, `welcome.tsx:17` |
| Warianty w prymitywach | 7 plików (plan 21 podaje 8) | Wygląd kompozycji jest rozproszony | `hero.tsx:174`, `card.tsx:25`, `surface.tsx:43`, `footer.tsx:253`, `header-utility.tsx:59`, `button.tsx:59,63,75`, `mobile-nav-panel.tsx:21,72` |
| Fonty | Lista `bunny(...)` w `vite.config.ts`; definicje wszystkich rodzin trafiają na każdą stronę | Krytyczny CSS ma 21,66 KB z 22 KB; dwie kolejne rodziny (ok. 0,5 KB) przekroczą limit | `vite.config.ts`, `resources/views/app.blade.php:86`, `scripts/check-bundle-budget.mjs:137` |
| Walidacja motywu | Tylko znane tokeny; odrzuca `url(`, `@import`, `{ } ; < >` i wartości ponad 200 znaków | Tokenami nie da się dodać fontu ani obrazu; robi to arkusz motywu | `app/Themes/ThemeValidator.php`, `Theme::TOKENS` |
| Licencje fontów | Kroje z buildu i proponowane dla FORMY mają w google/fonts plik `OFL.txt` | Pełny tekst przeczytany tylko dla Jost i Hanken Grotesk | repozytorium google/fonts |
| Realizacja: zdjęcia | W treści rich text pojedyncze obrazy zachowują proporcje (pion działa), mają podpis i osobny alt na język | Blok galerii kadruje do kwadratu; brak powiększenia | `resources/css/rich-text-blocks.css`, `RichTextRenderer` |
| Realizacja: parametry | Brak pól; na stronie szczegółu wystarcza dwukolumnowa tabela w treści | Parametrów nie ma na kafelkach listy | `app/Models/Project.php:41` |
| Sekcje | Hero, features, FAQ, opinie, artykuły, kontakt, CTA, portfolio, zespół, cennik | Brak „procesu” (zastępuje go features) i „zdjęcia z tekstem” (zastępuje je hero podstrony) | `app/Enums/HomeSectionType.php` |
| Jedna sekcja typu na język | Ogranicza tylko stronę główną; podstrony w trybie sekcji mogą powtarzać typy | Bez wpływu na FORMĘ | `HomeSection` (unikat język + typ), `FeatureShowcaseSeeder` |
| Media demo | `ASSETS` i plansze GD; `$only` wybiera, `$sync` tworzy warianty od razu | Nie da się podać pliku zdjęcia | `database/seeders/DemoMediaSeeder.php` |
| Teksty alternatywne (H3) | Jeden alt na zasób; tylko rich text ma alt na język | Okładka, hero i portret mają alt w języku rekordu | `MediaAsset`, `RichTextRenderer` |
| Nagłówek | Gość zawsze widzi „Zaloguj”; rejestracja i wyszukiwarka znikają, gdy są wyłączone | Brak przełącznika logowania (D6, PR 8) | `public-header.tsx:209-220`, `:295` |
| Reset demo (H1) | `demo:reset` odtwarza bazę z zasiewem, potem czyści cache aplikacji i odpowiedzi; co godzinę | Przypuszczenie: błąd zasiewu zostawi demo bez treści do następnego udanego resetu | `ResetDemoCommand`, `RebuildDemoDatabase`, `routes/console.php:72-76` |
| Sesje po resecie (H4) | Reset ich nie czyści | Przypuszczenie: przy sterowniku Redis przeżywają; niesprawdzone | brak wywołania w `ResetDemoCommand` i `RebuildDemoDatabase` |
| Formularz w demo | `BlockChangesInDemo` odrzuca każdy zapis poza logowaniem i wylogowaniem | Gość dema nie wyśle zapytania | middleware `BlockChangesInDemo`, [10](10-local-environment-deployment-and-logs.md) |
| Język rekordu | Zestaw `neutral` zapisuje angielski w rekordzie | Instalacja z domyślnym polskim pokazałaby angielskie treści | `database/seeders/NeutralDemoSeeder.php` |

## Wybrana architektura

### Gdzie leży jedno demo

Nazwa zestawu (`forma`) jest jednocześnie slugiem motywu i nazwą katalogów.

| Element | Miejsce |
| --- | --- |
| Struktura, teksty i lista zdjęć | `database/seeders/Demo/Forma/` |
| Motyw | `app/Themes/FormaTheme.php`, `resources/css/themes/forma.css` |
| Fonty i ich licencje | `resources/fonts/forma/` |
| Zdjęcia i rejestr licencji (w Git `starter-demos`) | `database/demo-images/forma/` |
| Rejestracja | `database/seeders/Demo/{Zestaw}/set.php` |
| Nazwa motywu w panelu | `lang/{pl,en,de}/themes/{slug}.php` |
| Dane scenariusza E2E | `tests/e2e/demo-sets/{zestaw}.json` |

Kod aplikacji nie zna nazwy dema. Występuje ona tylko w miejscach z tabeli, a wszystkie leżą w `demos/<zestaw>/` w `starter-demos`.

### Kompozycje

Da się je zebrać w jedno miejsce. Strukturę ekranu opisuje wpis w `resources/js/design-system/compositions.ts` (układ hero, portfolio, list i szczegółów, obecność CTA). Wygląd opisuje plik `resources/css/compositions/{nazwa}.css`, który wskazuje prymitywy przez `data-slot`. Ekrany pytają o układ, nie o nazwę kompozycji.

Nowa kompozycja z istniejących układów kosztuje przypadek enum, wpis w mapie i plik CSS. Ekrany i prymitywy zmienia dopiero nowy rodzaj układu. Arkusz kompozycji importuje tylko motyw, który jej używa, więc wspólny CSS nie rośnie z każdą kompozycją.

### Fonty dema

Pliki WOFF2 i deklaracje `@font-face` należą do motywu. Pobiera je tylko strona z tym motywem, a `vite.config.ts` się nie zmienia. FORMA to 10 plików, szacunkowo ok. 100 KB w repozytorium (zmierzono cztery).

### Zestaw demo

`Database\Seeders\Demo\DemoSetSeeder` zapisuje usługi, realizacje, podstrony, sekcje, menu i zdjęcia, a zestaw podaje treść. Korzystają z niego `neutral` w starterze i `forma` w `starter-demos`. Zdjęcie bierze się z pliku, a gdy go nie ma, powstaje plansza. Podmiana zdjęć to wgranie plików i `demo:reset`.

### Testy

| Kontrola | Zakres | Kiedy |
| --- | --- | --- |
| `DemoSetsTest` | każdy zestaw z konfiguracji: martwe linki, warianty obrazów, powtórny zasiew | CI |
| `ThemeContrastTest`, `ThemeAssetsTest` | każdy motyw z rejestru: kontrast AA, fonty, kompozycja | CI |
| `make e2e` | ścieżka na zestawie `neutral` | CI |
| `make e2e SET=forma` | ta sama ścieżka i 84 zrzuty | CI `starter-demos` po zmianie dema i ręcznie przed publikacją |

## Odrzucone warianty

| Wariant | Powód |
| --- | --- |
| Nowa kompozycja dla FORMY | Editorial ma już duże zdjęcia, nieregularny układ realizacji i znak w stopce. Różnicę dają motyw, fonty i zdjęcia. |
| Fonty w `vite.config.ts` lub w osobnym pliku z listą | Definicje trafiałyby na każdą stronę i przekroczyły budżet CSS. |
| Podniesienie budżetu CSS | Za dema płaciłaby każda strona klienta. |
| Rejestr branż, silnik wtyczek, multi-tenancy, page builder | Poza granicami zadania; FORMA ich nie potrzebuje. |
| Zdjęcia w Git startera | Każda wersja zdjęcia zostałaby w historii każdego projektu klienta. W `starter-demos` ten powód nie występuje. |
| Kopia seedera i testów na każde demo | Ten sam błąd trzeba by poprawiać w każdej kopii. |

## Koszt dema nr 2 (DENTALIS)

| | Dziś | Po PR 1–6 |
| --- | --- | --- |
| Nowe pliki | motyw, CSS, seeder z kopią metod, kopia testu, kopia scenariusza | motyw, CSS, 3 pliki zestawu, pliki fontów |
| Dopisane pliki | `vite.config.ts`, konfiguracja, 3 tłumaczenia, listy motywów w testach, `DemoMediaSeeder` | konfiguracja, 3 tłumaczenia, `demo-journeys.ts` |
| Nowa kompozycja, jeśli potrzebna | do 14 plików ekranów i prymitywów | enum, wpis w mapie, plik CSS |
| Poza kodem | brief, teksty PL/EN, ok. 20 zdjęć z licencjami, instalacja, odbiór | bez zmian |

Najdroższe pozostają brief, teksty i zdjęcia. Tego mechanizm nie skróci.

## Nowe demo w N krokach

Aktualna wersja jest w README `starter-demos`: te same kroki, ale pliki powstają w `demos/<zestaw>/`.

1. Brief według [design-craft](../../.agents/skills/foundation-ui/references/design-craft.md): odbiorca, jedna główna akcja, nastrój, kompozycja, kroje, paleta, teksty PL/EN, lista ujęć. Demo różni się od wcześniejszych w co najmniej 3 z 5: kompozycja, typografia, fotografia, rytm, nawigacja.
2. Wybierz istniejącą kompozycję. Nowa wymaga decyzji właściciela, przypadku enum, wpisu w `compositions.ts` i pliku CSS.
3. Motyw: klasa w `app/Themes/`, arkusz w `resources/css/themes/` z importem kompozycji, fonty z licencją w `resources/fonts/{zestaw}/`, nazwa w trzech językach panelu.
4. Zestaw: katalog `database/seeders/Demo/{Zestaw}/` z seederem, tekstami i listą zdjęć (własny prefiks UUID).
5. `database/seeders/Demo/{Zestaw}/set.php` zwraca `['{zestaw}' => {Zestaw}DemoSeeder::class]`. Od tej chwili zestaw obejmuje `DemoSetsTest`; powtórzony klucz przerywa wczytanie konfiguracji.
6. `tests/e2e/demo-sets/{zestaw}.json` (tablica `DemoJourney` z `tests/e2e/demo-journeys.ts`) i nazwa motywu w `lang/{pl,en,de}/themes/{slug}.php`, potem `make e2e SET={zestaw}`.
7. Zdjęcia do `database/demo-images/{zestaw}/`, wpisy w `licences.csv`.
8. Odbiór wizualny na zrzutach: 8 osi, każda co najmniej 4/5.
9. Instalacja: `APP_DEMO=true`, `DEMO_SEEDER`, języki, `DEMO_IMAGES_PATH`, pierwszy `demo:reset`.

## Lista PR-ów

| PR | Cel i pliki | Zależy od | Kryteria i testy | Ryzyko | Rozmiar | Zgoda |
| --- | --- | --- | --- | --- | --- | --- |
| [1. Teksty list katalogu](../superpowers/plans/2026-12-15-forma-pr1-catalog-copy-plan.md) | Tytuły i opisy list usług i realizacji; `lang/*/public.php` | – | Tytuły w języku strony; test Feature | Niskie | S | nie |
| [2. Kompozycje w jednym miejscu](../superpowers/plans/2026-12-15-forma-pr2-composition-registry-plan.md) | Mapa kompozycji i arkusze; 7 ekranów, 7 prymitywów | – | Wbudowane motywy bez zmian wyglądu; test kontraktu | Średnie: regresja wizualna | M/L | udzielona |
| [3. Baza zestawów](../superpowers/plans/2026-12-15-forma-pr3-demo-foundation-plan.md) | Wspólny seeder, zdjęcia z plików; `database/seeders/Demo/` | – | Zestaw `neutral` bez zmian; `DemoSetsTest` | Niskie | M | nie |
| [4. Motyw `forma`](../superpowers/plans/2026-12-15-forma-pr4-theme-plan.md) | Motyw, fonty, testy z rejestru | 2 | Kontrast AA, budżet bez zmian | Średnie: odbiór estetyczny | M | udzielona |
| [5. Zestaw `forma`](../superpowers/plans/2026-12-15-forma-pr5-demo-set-plan.md) | Treści PL/EN | 3, 4, 8 | `DemoSetsTest` dla `forma` | Niskie | M | udzielona |
| [6. E2E zestawu](../superpowers/plans/2026-12-15-forma-pr6-e2e-per-set-plan.md) | `make e2e SET=`, zrzuty, dokumentacja | 5 | 2 ścieżki, 84 zrzuty | Średnie: `Makefile` | M | nie |
| 7. Zdjęcia i odbiór | 18 plików poza Git, `licences.csv`, poprawki po krytyce | 6 | Komplet licencji, 8 osi ≥ 4/5 | Wysokie: zależy od zdjęć | M | udzielona; zdjęcia z Unsplash za zgodą właściciela z 2026-12-16 |
| [8. Link logowania](../superpowers/plans/2026-12-15-forma-pr8-login-link-plan.md) | Przełącznik w ustawieniach strony; migracja `site_settings.show_login_link` | – | Domyślnie bez zmian; testy Feature i nagłówka | Niskie | M | udzielona, z migracją |

Kolejność wdrożenia: 1, 2, 3, 8, 4, 5, 6, 7. PR 1, 2, 3 i 8 są od siebie niezależne. Względem zleconej kolejności zmieniają się dwie rzeczy: zdjęcia są ostatnie, bo czekają na właściciela, a E2E działa na planszach. Wgrywanie zdjęć jest częścią PR 3.

Odłożone, bez planu: pola parametrów realizacji i powiększanie zdjęć w treści. Nie blokują FORMY.

## Decyzje właściciela

Podjęte 2026-12-15. Rozważane warianty zostają w drugiej kolumnie.

| Decyzja | Warianty | Postanowienie i skutek |
| --- | --- | --- |
| D4: instalacje | Jedna przełączana; jedna na demo; zrzuty zamiast instalacji | **Jedna instalacja na demo**, na początek sama FORMA, kolejne po odbiorze każdego dema. Każda to baza, host z certyfikatem, `.env` z własnym `APP_KEY`, katalog zdjęć, procesy PHP, kolejki i SSR oraz reset co godzinę. Zużycie pamięci zmierzyć na pierwszej. |
| D6: link logowania | Zostaje; przełącznik w panelu; ukryty razem z rejestracją | **Przełącznik w panelu** (PR 8, migracja). FORMA ukrywa link, więc klient demo dostaje adres `/login`. |
| Kompozycja FORMY | Istniejąca albo nowa | **Editorial**. |
| Fonty i paleta | Fonty w motywie albo w `vite.config.ts` | **W motywie**: Jost i Hanken Grotesk, OFL 1.1. Paleta z briefu (`docs/forma-brief.md` w `starter-demos`). |
| Nowe `data-slot` | – | **Zaakceptowane** w zakresie PR 2. |
| Nazwa i teksty | FORMA albo inna | **FORMA**, teksty z planu PR 5. Podobieństwo do istniejących firm nadal nie jest sprawdzone. |
| Parametry realizacji | Tabela w treści albo pola | **Tabela**. Do pól wrócić, gdy drugie demo też będzie ich potrzebować na kafelkach. |
| Miejsce zdjęć | Poza Git; Git; Git LFS | 2026-12-15: poza Git. **2026-12-16: w Git `starter-demos`**, razem z rejestrem licencji ([wyżej](#osobne-repozytorium-dem)). |
| Język domyślny FORMY | Polski albo angielski | **Polski**. |
| E2E zestawów | Ręcznie albo na każdym PR | **Ręcznie** przed publikacją. |

## Niesprawdzone

- Żadnego testu, nowego buildu, scenariusza E2E ani ekranu nie uruchomiono w tej sesji. Kod w planach powstał z odczytu.
- Laravel Boost był niedostępny, więc nie użyto `search-docs` ani `database-schema`.
- Wpływ PR 2 na rozmiar CSS. Wcześniejsza symulacja dotyczyła wariantu z importem w `app.css`; plan każe zmierzyć wynik.
- Sesje po `demo:reset`, czas resetu z 18 zdjęciami i zużycie pamięci kilku instalacji.
- Wygląd kompozycji Editorial z prawdziwymi zdjęciami. Wcześniejszy prototyp miał ok. 3,5/5 i otwarte uwagi do kontrastu i formularza ([19](19-commercial-delivery-roadmap.md)).
- Podobieństwo nazw i nazwisk z dema do istniejących firm i osób.
