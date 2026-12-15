# Review planu 21 — motywy i profile branżowe

**Status — review read-only, 15 grudnia 2026.** Dotyczy dokumentu [21 — plan techniczny](21-industry-profiles-technical-plan.md) w rewizji `26386c2b` (branch `refactor/search-type-registry`, bez diffu, dwa pliki untracked). Niczego nie uruchamiano: wszystkie wnioski pochodzą z odczytu kodu, żaden nie jest potwierdzony testem ani przeglądarką. Review nie jest zgodą na implementację, migracje ani zmianę zabezpieczeń.

## 1. Executive summary

**APPROVE WITH CHANGES.** Kierunek jest właściwy: brak rejestru branż, forków i page buildera, profil jako kod zasiewu. Plan wymaga jednak korekt, zanim stanie się wykonywalny:

- Pomija istniejące sekcje stron (`page_sections`), które już dziś znoszą limit „jedna sekcja typu".
- Błędnie opisuje historię: wskazany commit nie jest w HEAD, a obok Formy istnieją dwa kolejne prototypy.
- Nie zauważa, że model realizacji jest branżowy (problem / rozwiązanie / rezultat, wszystkie wymagane).
- Etap 4 opiera się na ścieżkach, które nie istnieją (CLI do DAM) albo działają inaczej, niż zakłada (konflikt importu, reset).
- Odwraca kolejność z roadmapy 19 bez powiedzenia tego wprost.

## 2. Findings

### Potwierdzone w kodzie

#### F1 · High · reset demo raportuje sukces po nieudanym resecie

- **Fragment planu:** etap 4.5.
- **Dowód:** `app/Console/Commands/ResetDemoCommand.php:24-27` ignoruje kod wyjścia; `app/Providers/AppServiceProvider.php:190` zakazuje komend destrukcyjnych na produkcji; harmonogram `routes/console.php:72-76`.
- **Scenariusz:** demo z `APP_ENV=production` (szablon `deploy/env/production.env.example:10`) co godzinę wypisuje „The demo was reset", a baza nigdy się nie odtwarza.
- **Korekta:** zwracać kod `migrate:fresh` i sprawdzać wynik. Jak pogodzić zakaz z resetem, decyduje właściciel (D3).
- **Weryfikacja:** test udanego i nieudanego resetu na jednorazowej bazie; dziś testowana jest tylko odmowa (`tests/Feature/DemoModeTest.php:105`).

#### F2 · High · kierunek kompozycji przenika do panelu

- **Fragment planu:** etap 1.
- **Dowód:** `resources/views/app.blade.php:7` ustawia `data-direction` bez warunku powierzchni; `resources/css/app.css:168,182,198` nie wykluczają admina; blok admina (`app.css:275-363`) resetuje tylko fonty i promienie.
- Niezresetowane zostają `--heading-*` i `--section-scale` (`heading.tsx:25-28`, `section.tsx:22-26`) oraz klasy wariantów w `card.tsx:25`, `button.tsx:59-75`, `surface.tsx:43`.
- **Scenariusz:** pierwszy motyw z `layout()` innym niż Default (np. Industrial) daje w panelu nagłówki wersalikami, kwadratowe karty i przyciski bez cienia. Dziś błąd jest uśpiony, bo żaden motyw nie nadpisuje `app/Themes/Theme.php:48`.
- **Korekta:** nie emitować atrybutu dla powierzchni admina. Blade liczy powierzchnię tylko przy pierwszym renderze, więc trzeba też zdjąć atrybut przy przejściach Inertia public → panel, tak jak `data-surface`.
- **Weryfikacja:** test Blade plus zrzut panelu przy motywie testowym.

#### F3 · High · model realizacji jest branżowy

- **Fragment planu:** etap 3, wiersz „Parametry i opis realizacji".
- **Dowód:** migracja `2026_12_03_114619_create_projects_table.php:17-19`; `app/Http/Requests/Admin/Projects/StoreProjectRequest.php:83-85` (trzy pola wymagane); nagłówki na sztywno w `lang/pl/public.php:303-305`; brak kolumny treści, `PublicProjectController.php:130` zwraca `bodyHtml: null`.
- **Scenariusz:** realizacja wnętrza albo gabinetu wymaga wpisania „Problemu" i „Rezultatu", a publiczna strona pokazuje te nagłówki.
- **Korekta:** jedna migracja — treść (`body` w istniejącym formacie rich text / markdown) dla projektu i tłumaczeń, a trzy pola opcjonalne. Istniejący węzeł galerii rich text (`app/Services/Content/RichText/Gallery.php`) daje wtedy galerię bez osobnej relacji. Wymaga zgody na migrację (D2).
- **Weryfikacja:** test zapisu bez trzech pól i SSR treści.

#### F4 · High · plan pomija sekcje stron

- **Dowód:** `page_sections` bez unikalności typu (migracja `2026_11_27_120000_create_page_sections_table.php:15-26`); `PageSectionController.php:93-118` tworzy dowolną liczbę sekcji tego samego typu; współdzielone bloki w `content_blocks`. Limit dotyczy tylko strony głównej (`2026_09_28_101116_create_home_sections_table.php:24`).
- **Konsekwencja:** plan rozważa nowe typy treści, nie wiedząc, że mechanizm wielokrotnych sekcji już istnieje dla podstron.
- **Uwaga towarzysząca:** dwie sekcje jednego typu na stronie dostają to samo `id` (`BuildHomeSections.php:90`, `home-sections.tsx:74,78`).
- **Korekta:** opisać `page_sections` w stanie wyjściowym; limit na home zakwalifikować jako P2.

#### F5 · Medium · historia opisana nieściśle

- **Fragment planu:** akapit o prototypie w „Decyzji o kolejności prac".
- `59754b3c` nie jest przodkiem HEAD. Lokalna `codex/commercial-delivery` jest scalona (PR #171), a 8 późniejszych commitów oraz scalenie `f706d801` (łącznie 9) istnieje tylko na `origin`.
- Są tam trzy seedery (Forma, Pion, Sygnał). Sygnał używa już `ImportClientManifest` plus seedera dla menu i home, czyli wzorca z etapu 4.4.
- **Do odzyskania:** `serviceLinks()` z `PublicRelatedLinkData`, `contactUrl`, `NextSteps`, flaga `external` portfolio, poprawki importu z `f547c6fc`, scenariusze testów seederów.
- **Do zastąpienia:** sklejanie adresów z `APP_URL`, menu jako External, `leavesSite()`.

#### F6 · Medium · sprzeczność z roadmapą 19

- 19 (faza 3) wymaga trzech koncepcji przed wydzieleniem wspólnych wariantów; plan 21 robi odwrotnie i nazywa to „doprecyzowaniem".
- 19 ma już kartę pomiaru Formy: rubryka ≈ 3,5, blokery to placeholdery zamiast zdjęć i niezmierzone kryteria. To były blokery wizualne, nie techniczne.
- **Korekta:** jawnie zapisać zmianę kolejności i ograniczyć P0 do braków udowodnionych przez prototypy.

#### F7 · Medium · etap 4 zakłada nieistniejące ścieżki

- „Media przez istniejącą ścieżkę DAM": jedyne wejście to kontroler HTTP; `DemoMediaSeeder.php:91-110` omija akcję i skaner.
- Warianty powstają w kolejce (`DemoMediaSeeder.php:131`), a import wymaga gotowych wariantów (`MediaAsset.php:90-94`, `ImportClientManifest.php:190-193`). Przy kolejce innej niż sync zasiew z importem padnie.
- „Nie nadpisują ręcznych zmian": import rzuca konflikt i wycofuje całość (`ImportClientManifest.php:85-87`). Po ręcznej edycji lokalnie każdy kolejny zasiew kończy się błędem.
- „Paczka zastępuje przykłady": standardowy zasiew nie tworzy usług ani realizacji; `HomeSectionSeeder` i `NavigationMenuSeeder` pomijają istniejące dane, więc liczy się kolejność.

#### F8 · Medium · brak celów nawigacji (plan ma rację)

- `MenuItemType` i `HomeLinkTarget` nie mają list katalogów; External przyjmuje tylko adres absolutny (`MenuItemInputRules.php:83-93`).
- `menu_items.type` to `string(16)`, a akcje sekcji są w JSON, więc migracja nie jest potrzebna.

#### F9 · Medium · kompozycja jest rozsiana po ekranach

- Warunki `direction === '…'` w `projects/show.tsx:82,151`, `projects/index.tsx:69,90`, `services/index.tsx:63-106`, `services/show.tsx:76`, `home-sections.tsx:249,639`, `welcome.tsx:19`, `quote-cta.tsx:30`.
- **Konsekwencja:** piąta branża oznacza nowy przypadek enum i edycję ok. 8 plików. Przy 4 kierunkach to akceptowalne i nie wymaga rejestru wariantów.
- Fonty są wbudowywane w buildzie (`vite.config.ts:20-62`), a walidator motywu odrzuca `url(`. Nowa typografia to zawsze zmiana kodu, nie konfiguracja.

#### F10 · Low · drobne nieaktualności

- `resources/js/hooks/use-visual-direction.ts:4` wspomina usunięte `APP_DIRECTION`.
- ADR-029 wymienia 4 motywy, w kodzie jest 5 (Glass).
- `ThemeRegistry.php:31` ładuje motywy przez `glob`, więc motyw testowy wymaga podmiany rejestru w kontenerze.

### Przypuszczenia do sprawdzenia

- **H1.** `DatabaseSeeder.php:14` używa `WithoutModelEvents`, a cache stron i nawigacji czyści się przez zdarzenia Eloquent (`AppServiceProvider.php:93-104`). Sesje i cache w Redis przeżywają `migrate:fresh`. Po resecie mogą zostać stare strony.
- **H2.** Skala przenikania z F2 w przeglądarce.
- **H3.** Teksty alternatywne zdjęć są na zasobie DAM; nie sprawdzono, czy są tłumaczone.
- **H4.** Zestaw demo musi zachować konto `DemoContent::USER_EMAIL`, inaczej logowanie demo zwraca 404 (`DemoLoginController.php:24-25`).

## 3. Macierz gotowości startera

| Obszar | Stan obecny | Luka | Rekomendacja | Priorytet |
| --- | --- | --- | --- | --- |
| Motyw (tokeny, wybór, podgląd) | Działa; podgląd nie trafia do cache (zalogowany nie jest cache'owany) | Brak testu kompozycji innej niż Default | Motyw testowy i testy | P0 |
| Izolacja panelu | Tokeny motywu izolowane | Kierunek przenika (F2) | Poprawka szablonu | P0 |
| Cele nawigacji | 6 typów menu, 6 celów akcji | Brak list katalogów | Dodać 2 + 2 przypadki | P0 |
| Portfolio na home | Ręczne pozycje, link zawsze zewnętrzny | Brak powiązania z realizacjami | `projectIds` w JSON | P0 |
| Detal realizacji i usługi | SSR, SEO, hreflang | Brak usług, kontaktu, treści | Odzyskać z `origin` + F3 | P0 |
| Galeria realizacji | `Gallery` w DS, węzeł galerii w rich text | Projekt nie ma treści | Rozwiązuje F3 | P0 |
| Reset demo | Co godzinę | F1, H1 | Naprawa i test | P0 |
| Wybór zestawu demo | Brak | Reset ma `--seed` na sztywno | Klucz w `config/demo.php` | P1 |
| Media w zasiewie | Generowane GD, bez skanera | Brak ścieżki CLI, wyścig kolejki | Synchroniczny ingest przez akcję | P1 |
| Link logowania w nagłówku | Zawsze dla gościa (`public-header.tsx:209-220`) | Brak przełącznika | Ustawienie w panelu | P1 |
| Wiele sekcji typu | Jest na podstronach | Home: jedna na typ | Odłożyć | P2 |
| Manifest v1 | Firma, logo, FAQ, usługi, realizacje | Bez menu, home, SEO, galerii | Nie rozszerzać teraz | P2 |

## 4. Rekomendowana architektura

- **Motyw** — wygląd: tokeny, kompozycja, efekt. Bez zmian względem ADR-029.
- **Kierunek kompozycji** — zamknięty enum w DS. Nowy przypadek dopiero z briefu konkretnej branży.
- **Konfiguracja instalacji** — `.env`: języki, moduły, domyślny motyw, tryb demo.
- **Zestaw demonstracyjny** — klasa seedera plus paczka `client.yaml` z tekstami. To jest „profil"; osobny byt ani rejestr nie są potrzebne.
- **Wybór zestawu** — jeden klucz w `config/demo.php` z zamkniętą listą dozwolonych seederów, czytany tylko przez reset. Proponowana nazwa `DEMO_SEEDER` zamiast `DEMO_PROFILE`: opisuje dokładnie to, co robi, i nie sugeruje zachowania aplikacji w czasie żądania.
- **Projekt klienta** — bez zmian: `init-project --theme`, `--manifest`, `--remove-demo` (runbook 16). Nie używa resetu ani klucza demo.
- **Lokalizacja** — seedery i teksty w repo startera (pięć zestawów to mało kodu). Zdjęcia poza gitem, pobierane po sumie kontrolnej. Osobne repo dopiero, gdy zestawy zaczną blokować wydania fundamentu.

```mermaid
flowchart LR
  subgraph Instalacja
    ENV[".env: języki, moduły, APP_THEME, APP_DEMO"]
    DS["config/demo: dozwolony seeder"]
  end
  subgraph Zasiew
    BASE["Seedery bazowe: role, formularze, strony prawne"]
    PACK["Seeder zestawu + client.yaml"]
    MEDIA["Ingest mediów przez akcję DAM (sync)"]
    IMP["ImportClientManifest v1"]
  end
  DB[("Zwykłe rekordy: usługi, realizacje, sekcje, menu, ustawienia")]
  THEME["Theme → tokeny + VisualDirection"]
  SSR["Kontrolery → Laravel Data → Inertia SSR"]
  UI["Prymitywy DS + kompozycja wg kierunku"]
  ENV --> THEME
  DS --> PACK
  BASE --> DB
  PACK --> MEDIA --> IMP --> DB
  PACK -->|menu, home| DB
  DB --> SSR --> UI
  THEME --> UI
  PANEL["Panel: treści, motyw"] --> DB
  PANEL --> THEME
```

## 5. Zakres zmian w design systemie

- **Bez zmian:** `Hero` (split, overlay), `CoverList`, `SplitLayout`, `Section`, `Container`, `Gallery`, `CTA`, `Footer`, `ContactSection`, tokeny light/dark.
- **Rozszerzyć teraz:** tylko `NextSteps` z gałęzi `origin` (dwa miejsca użycia: detal usługi i realizacji) oraz poprawkę izolacji panelu.
- **Decyzja designowa:** kadr pionowy obrazu (`image.tsx:47` ma tylko `wide` i `square`), miniatury galerii inne niż kwadrat, trzeci układ hero, wariant nagłówka i stopki. Żadne z nich nie ma dziś dwóch potwierdzonych miejsc użycia.
- **Odłożyć do layoutów:** sekcja „zdjęcie z opisem", pary etykieta–wartość, nowe kierunki, nowe fonty.

## 6. Nadmiarowe elementy planu

- **Etap 3 jako blokada.** Trzy z czterech wierszy to pytania bez briefu. Zostawić tylko decyzję o treści realizacji (F3), reszta do pierwszego briefu.
- **„Profil" jako pojęcie.** W 19 „profil" znaczy co innego (infrastruktura); wystarczy „zestaw demonstracyjny".
- **Sprawdzanie zgodności ustawień przez profil.** Importer już waliduje języki; osobna warstwa to zalążek frameworka.
- **Sprzątanie osieroconych plików i wznawianie kolejki.** Przy synchronicznym ingestcie w zasiewie niepotrzebne.
- **Pełny audyt 360/768/1440, kontrast, LCP na neutralnych danych** (etap 5). Mierzy istniejące widoki, nie fundament; należy do odbioru wizualnego pierwszego projektu.
- **Rozszerzanie manifestu o menu i home.** Słusznie odroczone; utrzymać.

## 7. Poprawiona kolejność implementacji

| # | Cel i zakres | Zależy od | Kryteria i testy | Ryzyko | Rozmiar | Zgoda |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Reset demo zwraca prawdziwy wynik; czyszczenie cache po resecie | — | Test sukcesu i porażki na jednorazowej bazie | Średnie | S | Polityka resetu na produkcji (D3) |
| 2 | Kierunek tylko na powierzchni publicznej; motyw testowy; testy 4 kierunków w SSR | — | Pest: atrybut w HTML i props; brak w panelu | Niskie | M | — |
| 3 | Cele list usług i realizacji w menu i akcjach sekcji | — | Pest PL/EN, walidacja, cache nawigacji | Niskie | M | — |
| 4 | Odzyskanie z `origin`: powiązane usługi, kontakt z detalu, `NextSteps`, poprawki importu | 3 | Testy z gałęzi, `ui-contract` | Niskie | M | Właściciel DS (`NextSteps`) |
| 5 | Portfolio z wybranych realizacji; link wewnętrzny | 3 | Kolejność, szkic, brak tłumaczenia, usunięcie, stare dane ręczne | Średnie | M | — |
| 6 | Treść realizacji i opcjonalne trzy pola | — | Zapis, SSR, galeria, stare rekordy | Średnie | L | Migracja (D2) |
| 7 | Wybór seedera demo; rozdzielenie seederów bazowych; synchroniczny ingest mediów | 1, 6 | Dwukrotny zasiew, pełny reset, brak pliku | Wysokie | L | Zmiana zachowania demo |
| 8 | Neutralny zestaw PL/EN i E2E ścieżki home → realizacja → usługa → kontakt | 2–7 | Playwright, pierwszy HTML | Niskie | M | — |

PR 1–3 i 6 są niezależne i mogą iść równolegle.

## 8. Definition of Ready

- PR 1–6 scalone, kontrole przez Makefile zielone, SHA w raporcie.
- Motyw testowy z każdym z 4 kierunków renderuje home, listy i detale w SSR, a panel nie dostaje atrybutu kierunku.
- Ścieżka home → realizacja → usługa → kontakt działa w PL i EN bez adresów zewnętrznych.
- Realizację da się zapisać i opublikować z treścią i kilkoma zdjęciami, bez pól problem / rozwiązanie / rezultat.
- Reset demo ma test udanego przebiegu.
- Właściciel rozstrzygnął D1–D4.

PR 7–8 nie blokują startu projektowania; blokują publikację demo.

## 9. Decyzje wymagające właściciela

- **D1 — kolejność względem roadmapy 19.** Rekomendacja: wąski fundament (PR 1–6), potem pierwszy brief, a rozszerzenia DS z briefu. Skutek: wyniki pomiarów Formy z 19 trzeba oznaczyć jako historyczne.
- **D2 — migracja realizacji.** Rekomendacja: treść plus opcjonalne trzy pola. Alternatywa (relacja zdjęć i tabela parametrów) to dwie tabele i dwa edytory więcej.
- **D3 — reset na produkcji.** Rekomendacja: demo zostaje w `APP_ENV=production`, a zakaz komend destrukcyjnych jest zdejmowany tylko przy `APP_DEMO=true`. To zmiana zabezpieczenia; alternatywą jest osobne środowisko `demo`.
- **D4 — ile instalacji demo.** Jedna instalacja to jeden zestaw, więc pięć branż oznacza pięć baz, pięć resetów co godzinę i pięć kont demo. Rekomendacja: zacząć od jednej i dodawać po odbiorze każdego projektu.
- **D5 — zdjęcia.** Rekomendacja: poza gitem, z zapisanym źródłem i licencją. W 19 brak praw do zdjęć był blokerem Formy.
- **D6 — link logowania.** Rekomendacja: przełącznik w panelu (klient konfiguruje sam); dotyczy tylko widoczności, nie dostępu.

## 10. Konkretne poprawki do dokumentu 21

- **Zachować:** podział odpowiedzialności, akapit o braku forków i wielodostępności, etap 2, zastrzeżenie o zgodach.
- **Poprawić — akapit o prototypie:** „Lokalna gałąź `codex/commercial-delivery` jest scalona (PR #171). Osiem późniejszych commitów, w tym `59754b3c`, istnieje tylko na `origin` i zawiera trzy seedery: Forma, Pion, Sygnał. Odzyskujemy powiązane usługi, kontakt z detalu, `NextSteps` i poprawki importu; zastępujemy adresy z `APP_URL` i menu zewnętrzne."
- **Poprawić — wiersz „Strona główna":** dopisać „Podstrony w trybie sekcji (`page_sections`) pozwalają na wiele sekcji jednego typu i współdzielone bloki."
- **Poprawić — wiersz „Realizacje":** dopisać „Pola problem, rozwiązanie i rezultat są wymagane, a model nie ma treści."
- **Poprawić — wiersz „Demo":** „Reset nie sprawdza wyniku `migrate:fresh` i na `APP_ENV=production` nie wykonuje się, raportując sukces."
- **Rozszerzyć — etap 1:** jawny krok „nie emitować `data-direction` na powierzchni admina".
- **Rozszerzyć — etap 4:** „Import traktuje ręczną edycję jako konflikt i wycofuje całość; zasiew zestawu musi to obsłużyć jawnie" oraz „ścieżka CLI do DAM nie istnieje i wymaga decyzji".
- **Przenieść:** etap 3 (poza treścią realizacji) i punkt o audycie wizualnym z etapu 5 do sekcji „Do pierwszego briefu".
- **Usunąć:** nazwę `DEMO_PROFILE` i słowo „profil" jako byt; zastąpić „zestawem demonstracyjnym" i kluczem w `config/demo.php`.
- **Dodać:** sekcję „Relacja do roadmapy 19" z jawną zmianą kolejności fazy 3.

## Ograniczenia review

- Nie uruchomiono testów, buildu, seedów ani przeglądarki.
- Część ustaleń o imporcie, seederach, trybie demo i gałęzi `origin/codex/commercial-delivery` pochodzi od dwóch delegatów read-only; kluczowe (F1, F5, F6, F7) zweryfikowano ponownie w kodzie.
- Dokumenty 00, 01 i 20 czytano fragmentami.
