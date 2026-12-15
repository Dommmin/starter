# 21 — Przygotowanie startera do motywów i zestawów demonstracyjnych

**Status — propozycja po review, czeka na decyzje właściciela D1–D6.**

Podstawą są [niezależne review](21-industry-profiles-review.md) wykonane dla rewizji `26386c2b` oraz weryfikacja każdej uwagi w kodzie w rewizji `fab7035e` (HEAD, 15 grudnia 2026). Jedyna różnica merytoryczna między tymi rewizjami to `d1d815e6`, który naprawił reset demo — uwaga F1 nie opisuje już obecnego kodu. Plan nie upoważnia do implementacji, migracji, zmian zabezpieczeń, dodania zależności ani wdrożenia. Odbiór techniczny i akceptacja wizualna należą do człowieka.

## Relacja do roadmapy 19

[Faza 3](19-commercial-delivery-roadmap.md#L157) wymaga trzech kompletnych koncepcji przed wydzieleniem wspólnych wariantów. **Ten plan jawnie zmienia kolejność — D1, otwarta.** Najpierw usunąć potwierdzone luki techniczne na neutralnych danych (PR 1–6), potem rozpocząć pierwszy brief. Nowe warianty DS oceniać dopiero na podstawie potrzeb z briefu. PR 7–8 warunkują publikację demo, nie rozpoczęcie projektowania. Zmiana kolejności wymaga decyzji właściciela i korekty w 19.

Karty pomiaru Formy, Piona i Sygnału ([19:206](19-commercial-delivery-roadmap.md#L206), [19:216](19-commercial-delivery-roadmap.md#L216), [19:226](19-commercial-delivery-roadmap.md#L226)) traktować jako historyczne. Średnia ≈ 3,5 była poniżej progu 4, blokery były wizualne (placeholdery zamiast zdjęć, nieoceniona ponownie sekcja realizacji), a czas człowieka i koszt AI pozostały niezmierzone. Karty przypisują prototypy do PR #171 i commita `59754b3` ([19:208](19-commercial-delivery-roadmap.md#L208)), którego nie ma w HEAD — rozbieżność do poprawy w 19.

### Co odzyskać z prototypów

Lokalna gałąź `codex/commercial-delivery` (`c485c88f`) jest scalona w PR #171 (`d7b07168`). Osiem późniejszych commitów, w tym `59754b3c`, istnieje tylko na `origin/codex/commercial-delivery` (`f05648e6`); razem ze scaleniem `f706d801` to dziewięć rewizji poza HEAD. Są tam trzy seedery demonstracyjne: `FormaStudioSeeder`, `PionInstalacjeSeeder` i `SygnalDoradztwoSeeder`. Sygnał łączy `ImportClientManifest` z kodem zasiewu menu i sekcji strony głównej.

- **Odzyskujemy:** `serviceLinks()` i `contactUrl` z danych detalu, komponent `NextSteps`, flagę `external` portfolio i scenariusze testów seederów. Z `f547c6fc` przenosimy zachowanie tłumaczeń przy pominiętym polu i możliwość powiązania wielu realizacji z tą samą usługą.
- **Zastępujemy:** sklejanie adresów z `APP_URL`, wewnętrzne pozycje menu typu `External` i heurystykę `leavesSite()` jawnymi celami i nazwanymi trasami. Nie kopiować całych seederów.

## Stan wyjściowy i luki

| Obszar | Stan w badanej rewizji | Luka i priorytet |
| --- | --- | --- |
| Motyw i panel | Pięć motywów, w tym [Glass](../../app/Themes/GlassTheme.php), dziedziczy Default z [Theme](../../app/Themes/Theme.php#L48-L51). [VisualDirection](../../app/Enums/VisualDirection.php#L13-L22) obejmuje też Editorial, Industrial i Professional. | P0. [Blade](../../resources/views/app.blade.php#L7) emituje `data-direction` także w panelu. [app.css](../../resources/css/app.css#L168) nie wyklucza admina, a blok panelu ([app.css:275](../../resources/css/app.css#L275)) resetuje tylko fonty i promienie. [Hook](../../resources/js/hooks/use-visual-direction.ts#L4) nadal opisuje dawne `APP_DIRECTION`. |
| Strona główna i podstrony | Na [stronie głównej](../../database/migrations/2026_09_28_101116_create_home_sections_table.php#L24) obowiązuje jedna sekcja typu na język. Podstrony w trybie sekcji ([page_sections](../../database/migrations/2026_11_27_120000_create_page_sections_table.php#L15-L26)) pozwalają na wiele sekcji jednego typu i współdzielone [bloki](../../database/migrations/2026_11_28_120000_create_content_blocks_table.php) w `content_blocks`; [kontroler](../../app/Http/Controllers/Admin/Pages/PageSectionController.php#L93) tworzy dowolną liczbę wystąpień. | P2. Odłożyć zniesienie limitu na stronie głównej. Przy powtórzeniu typu [kotwica](../../app/Actions/Home/BuildHomeSections.php#L90) zależy od typu, więc [renderer](../../resources/js/components/home/home-sections.tsx#L74) może powielić HTML `id`. |
| Portfolio i nawigacja | Ręczne [portfolio](../../app/Data/Home/PortfolioItemData.php) powiela tytuł, okładkę i adres. Linki traktowane są jako zewnętrzne. Istnieją nazwane trasy katalogów. | P0. Brak wyboru realizacji i celów list w [menu](../../app/Enums/MenuItemType.php) oraz [akcjach](../../app/Enums/HomeLinkTarget.php). `External` wymaga adresu absolutnego. |
| Realizacje | [Projekt](../../app/Models/Project.php) ma okładkę, tłumaczenia, SEO i powiązane usługi. Pola problem, rozwiązanie i rezultat są wymagane w [formularzu](../../app/Http/Requests/Admin/Projects/StoreProjectRequest.php#L128-L130) i w tłumaczeniach ([tamże:83-85](../../app/Http/Requests/Admin/Projects/StoreProjectRequest.php#L83-L85)), a model nie ma treści. | P0. Projekt i tłumaczenia nie mają pola treści. [Kontroler](../../app/Http/Controllers/Content/PublicProjectController.php#L130) zwraca `bodyHtml: null`, bez galerii i linków do usług. Nagłówki trzech pól są na sztywno w [lang/pl/public.php](../../lang/pl/public.php#L303-L305). [QuoteCta](../../resources/js/components/content/quote-cta.tsx#L30) pomija Editorial. |
| Import | [Manifest v1](../../app/Support/Import/ClientManifest.php) obejmuje nazwę, logo, FAQ, usługi, realizacje, tłumaczenia i relacje. [Importer](../../app/Actions/Import/ImportClientManifest.php#L87) wymaga gotowych obrazów w DAM i traktuje ręczną edycję zarządzanego rekordu jako konflikt z wycofaniem całej transakcji. | P1. Brak wejścia CLI do DAM. P2. Menu, strona główna i galerie pozostają poza manifestem. |
| Demo | [Harmonogram](../../routes/console.php#L72-L76) zleca reset co godzinę przy włączonym demo. [Reset](../../app/Console/Commands/ResetDemoCommand.php#L27-L47) zwraca kod przebudowy, sprawdza konto demonstracyjne i czyści cache po sukcesie; testy obejmują sukces, porażkę i brak konta ([DemoModeTest.php](../../tests/Feature/DemoModeTest.php#L119)). | P1. Brak wyboru zestawu. Zachowanie opisane w F1 jest naprawione w `d1d815e6`. Wyjątek od zakazu komend destrukcyjnych jest już w kodzie ([RebuildDemoDatabase.php](../../app/Actions/Demo/RebuildDemoDatabase.php#L29-L35)) — jego zakres potwierdza D3. |

## Proponowany podział odpowiedzialności

| Element | Odpowiedzialność | Granica |
| --- | --- | --- |
| Motyw | Paleta, typografia, wybór istniejącej kompozycji i dekoracji według [ADR-029](05-design-system-and-frontend.md#adr-029-motywy-strony-publicznej--2026-12-08) | Zmiana motywu zachowuje treści, menu, języki i moduły. |
| Konfiguracja instalacji | Języki, domyślny motyw, [moduły](../../config/modules.php), rejestracja i tryb demo | Zasiew nie zapisuje `.env` ani nie włącza dostępu administracyjnego. |
| Zestaw demonstracyjny | Klasa seedera i `client.yaml` w repozytorium, teksty i tłumaczenia ze stabilnymi kluczami, zdjęcia według D5 | Seeder ustala menu, sekcje i kolejność. Aplikacja podczas żądania czyta zwykłe rekordy bez dostępu do paczki. |

Jedna instalacja obsługuje jeden zestaw. Proponowany klucz `seeder` w [config/demo.php](../../config/demo.php) (`DEMO_SEEDER`) odczytuje wyłącznie reset. Wartość wskazuje pozycję z zamkniętej listy seederów. Brak wartości zachowuje dotychczasowe działanie, a nieznana wartość przerywa operację przed zmianą danych. Wyboru nie można przekazać w żądaniu ani jako dowolnej ścieżki. W 19 słowo „profil" oznacza profil infrastruktury; tutaj używamy wyłącznie „zestaw demonstracyjny".

Projekt klienta zachowuje [procedurę 16](16-new-client-runbook.md) bez resetu i klucza demo. [Inicjalizacja](../../app/Console/Commands/InitProjectCommand.php) działa lokalnie i w testach. Ustawienie `--theme`, import `--manifest` i usunięcie przykładów `--remove-demo` to osobne operacje.

Wspólny kod rozwijamy w jednej linii. Gałęzie robocze służą do przygotowania zmian. Nie przewidujemy stałych forków branżowych, warunków zależnych od marki w React lub kontrolerach, przełączania branży na działającej bazie, wielodostępności ani nowego kreatora stron.

## Zakres techniczny

### Motyw i izolacja panelu (PR 2)

- Podstawić w kontenerze testowy [rejestr](../../app/Themes/ThemeRegistry.php#L31), bo produkcyjny wyszukuje klasy przez `glob`. Sprawdzić cztery kierunki i kolejność wyboru według [ThemeResolver](../../app/Themes/ThemeResolver.php) — podgląd administratora, zapis w panelu, `APP_THEME`, Studio. Poprawić komentarz hooka.
- **Nie emitować `data-direction` na powierzchni admina.** Blade liczy powierzchnię tylko przy pierwszym renderze, a [syncSurface](../../resources/js/lib/page-resolver.ts#L84) utrzymuje wyłącznie `data-surface`, więc atrybut kierunku trzeba zdjąć przy wejściu do panelu i odtworzyć na stronie publicznej dla kierunku innego niż Default.
- Porównać pierwszy HTML z danymi Inertia, także po zakończeniu podglądu. Sprawdzić izolację cache i zmianę motywu bez ponownego importu.

### Katalogi, strona główna i kontakt (PR 3–5)

- Dodać cele list usług i realizacji w menu oraz akcjach sekcji. Adresy generuje backend z nazwanej trasy i języka. Zachować obsługę istniejących odnośników zewnętrznych.
- Zachować ręczne portfolio jako tryb domyślny dla istniejących danych. Dodać wybór uporządkowanych identyfikatorów realizacji w panelu. Dla usług ocenić wykorzystanie obecnej sekcji Features przed dodaniem nowego typu.
- Rozwiązywać odwołania zbiorczo. Zachować kolejność redaktora, pomijać niedostępne tłumaczenia i nieopublikowane rekordy. Ukrywać pustą sekcję oraz prowadzące do niej akcje. Sprawdzić unieważnianie cache po zmianie publikacji, sluga i okładki.
- Udostępnić powiązane usługi w publicznych danych projektu oraz lokalizowany kontakt z detalu usługi. Sprawdzić również brak aktywnej sekcji kontaktu. Uporządkować ogólne etykiety katalogów w tłumaczeniach.

**Odbiór.** W PL i EN działa przejście od strony głównej przez realizację i usługę do kontaktu w tej samej karcie. Edycja projektu aktualizuje wszystkie odwołania. Stare sekcje ręczne nadal można odczytać i zapisać. Testy obejmują usunięcie, zmianę kolejności, brak tłumaczenia i cofnięcie publikacji.

Dwa nowe typy menu zmieszczą się w `string(16)`, a akcje sekcji i uporządkowane `projectIds` w JSON. Propozycja nie wymaga migracji dla nawigacji. Dla linków wewnętrznych ustawiać `external` na podstawie źródła. Jedynym proponowanym teraz rozszerzeniem DS jest `NextSteps` na detalach usługi i realizacji.

### Treść realizacji (PR 6, D2)

W jednej migracji dodać `body` do realizacji i tłumaczeń oraz dopuścić brak trzech dotychczasowych pól. Użyć istniejącego edytora i [węzła galerii](../../app/Services/Content/RichText/Gallery.php) z DAM. Zachować stare rekordy, ukryć puste nagłówki i sprawdzić usunięcie medium. Utrzymać zgodność v1 — [manifest](../../app/Support/Import/ClientManifest.php) korzysta z reguł formularza i odczytuje trzy klucze bezpośrednio. Po zmianie walidacji przetestować import starszej paczki.

### Import i reset (PR 1 i 7)

1. Zachować zwracanie kodu przebudowy, sprawdzenie konta demonstracyjnego i czyszczenie cache z `d1d815e6`. Przed ogłoszeniem sukcesu sprawdzić kompletność zasiewu. Zachować odmowę poza demo. Zakres wyjątku od zakazu komend destrukcyjnych zależy od D3.
2. Przed resetem sprawdzić klucz zestawu, dostępność plików i sumy kontrolne. Walidację języków pozostawić importerowi. Oddzielić dane bazowe (role, formularze i strony prawne) od przykładów. [Standardowy zasiew](../../database/seeders/DatabaseSeeder.php) nie tworzy usług ani realizacji. Ustalić kolejność, bo [menu](../../database/seeders/NavigationMenuSeeder.php#L105) i [sekcje](../../database/seeders/HomeSectionSeeder.php#L133) pomijają istniejące wpisy.
3. **Ścieżka CLI do DAM nie istnieje i wymaga decyzji.** Obecna [akcja](../../app/Actions/Media/StoreMediaAsset.php) przyjmuje plik z HTTP, a [DemoMediaSeeder](../../database/seeders/DemoMediaSeeder.php#L96) zapisuje zasób bez akcji i skanera. Propozycja zakłada synchroniczne przetwarzanie przez akcję z zachowaniem kontroli plików i zasad skanowania. Przed importem potwierdzić status `Clean` i gotowe warianty.
4. **Import traktuje ręczną edycję zarządzanego rekordu jako konflikt i wycofuje całość** ([ImportClientManifest.php:87](../../app/Actions/Import/ImportClientManifest.php#L87)); zasiew zestawu musi to obsłużyć jawnie. Uruchomić import v1, a konflikt zatrzymać z czytelnym błędem bez nadpisania zmian. Dopiero po sukcesie odwzorować klucze na rekordy i zapisać menu oraz sekcje w typowanym kodzie seedera.
5. Odróżnić ponowienie zasiewu od pełnego resetu, który usuwa ręczne zmiany. Transakcja importu nie cofnie przebudowy bazy ani zapisu plików. Po częściowej awarii zgłosić niepowodzenie i sprawdzić ponowienie na odizolowanej instalacji demo.

## Kolejność wdrożenia po akceptacji

| # | Cel i zakres | Zależy od | Kryteria i testy | Ryzyko | Rozmiar | Wymagana zgoda |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Reset demo zwraca prawdziwy wynik; czyszczenie cache po resecie | — | Test sukcesu i porażki na jednorazowej bazie | Średnie | S | Polityka resetu na produkcji (D3) |
| 2 | Kierunek tylko na powierzchni publicznej; motyw testowy; testy 4 kierunków w SSR | — | Pest: atrybut w HTML i props; brak w panelu | Niskie | M | — |
| 3 | Cele list usług i realizacji w menu i akcjach sekcji | — | Pest PL/EN, walidacja, cache nawigacji | Niskie | M | — |
| 4 | Odzyskanie z `origin`: powiązane usługi, kontakt z detalu, `NextSteps`, poprawki importu | 3 | Testy z gałęzi, `ui-contract` | Niskie | M | Właściciel DS (`NextSteps`) |
| 5 | Portfolio z wybranych realizacji; link wewnętrzny | 3 | Kolejność, szkic, brak tłumaczenia, usunięcie, stare dane ręczne | Średnie | M | — |
| 6 | Treść realizacji i opcjonalne trzy pola | — | Zapis, SSR, galeria, stare rekordy | Średnie | L | Migracja (D2) |
| 7 | Wybór seedera demo; rozdzielenie seederów bazowych; synchroniczny ingest mediów | 1, 6 | Dwukrotny zasiew, pełny reset, brak pliku | Wysokie | L | Zmiana zachowania demo |
| 8 | Neutralny zestaw PL/EN i E2E ścieżki home → realizacja → usługa → kontakt | 2–7 | Playwright, pierwszy HTML | Niskie | M | — |

PR 1–3 i 6 są niezależne i mogą iść równolegle. Kreska oznacza brak dodatkowej zgody zakresowej. Zmiany schematu, zabezpieczeń, ról i zależności wymagają oddzielnej zgody na konkretny zakres. Rozszerzenia DS wymagają uzasadnienia, dwóch miejsc użycia i zgody właściciela według [ADR-019](05-design-system-and-frontend.md). Obowiązują [reguły testów](03-testing-and-quality.md) i [rejestr komponentów](13-component-registry.md).

**Stan PR 1.** Zachowanie z wiersza 1 jest już w HEAD (`d1d815e6`, PR #233): kod wyjścia, sprawdzenie konta demonstracyjnego, czyszczenie cache i cztery testy w [DemoModeTest.php](../../tests/Feature/DemoModeTest.php#L119). Pozostaje sprawdzenie na jednorazowej bazie oraz rozstrzygnięcie D3, bo wyjątek od zakazu komend destrukcyjnych jest już zaimplementowany.

## Definition of Ready

Warunki rozpoczęcia pierwszego briefu według propozycji D1:

- [ ] PR 1–6 scalone, kontrole przez Makefile zielone, SHA w raporcie.
- [ ] Motyw testowy z każdym z 4 kierunków renderuje home, listy i detale w SSR, a panel nie dostaje atrybutu kierunku.
- [ ] Ścieżka home → realizacja → usługa → kontakt działa w PL i EN bez adresów zewnętrznych.
- [ ] Realizację da się zapisać i opublikować z treścią i kilkoma zdjęciami, bez pól problem / rozwiązanie / rezultat.
- [ ] Reset demo ma test udanego przebiegu.
- [ ] Właściciel rozstrzygnął D1–D4.

PR 7–8 nie blokują startu projektowania; blokują publikację demo. Neutralny zestaw PL/EN obejmuje dwie usługi, trzy realizacje, różne slugi, obrazy testowe, szkic i brakujące tłumaczenie. Sprawdzić również instalację bez wyboru zestawu, izolację bazy, plików, cache i kolejek od klientów oraz blokadę zapisu i wysyłki formularzy w publicznym demo. Zapis kontaktu sprawdzić osobno poza demo.

## Do pierwszego briefu

- Ocenić, czy treść z galerią wystarcza do prezentacji parametrów. Pary etykieta–wartość rozważyć przy potrzebie niezależnej edycji. Dla zdjęcia z opisem zespołu lub procesu sprawdzić dostępne sekcje.
- Sprawdzić akcje nagłówka przy wyłączonej rejestracji i wyszukiwarce, w tym widoczność [logowania](../../resources/js/design-system/primitives/public-header.tsx) według D6.
- Ocenić na konkretnych użyciach pionowe kadry, miniatury galerii, warianty hero, nagłówka i stopki. Zachować istniejące prymitywy. Warunki kierunku są rozproszone w widokach. Nowy kierunek wymaga decyzji DS, a dodanie fontu do [buildu](../../vite.config.ts) wymaga zmiany kodu. [Walidator](../../app/Themes/ThemeValidator.php#L14) odrzuca `url(`.
- Przy odbiorze wizualnym pierwszego projektu sprawdzić 360, 768 i 1440 px, oba tryby kolorystyczne, klawiaturę, powiększenie 200%, kontrast, kadrowanie, budżet JS oraz wpływ zdjęć na LCP i CLS.

## Hipotezy do sprawdzenia

Punkty do weryfikacji, nie ustalenia:

- **H1.** Czy wyłączenie zdarzeń w [DatabaseSeeder](../../database/seeders/DatabaseSeeder.php#L14) i zachowanie cache lub sesji Redis pozostawiają po resecie stare strony albo nawigację? Porównać odpowiedzi przed resetem i po nim. Czyszczenie cache w `d1d815e6` nie odpowiada za sesje.
- **H2.** Jak duży jest wpływ kierunku na panel w przeglądarce? Porównać zrzuty, nagłówki, odstępy, karty i przyciski przy zmianach powierzchni.
- **H3.** Czy teksty alternatywne zasobów DAM można tłumaczyć i czy galeria wyświetla właściwy język?
- **H4.** Czy logowanie demo wymaga zachowania konta `DemoContent::USER_EMAIL`? [Kontroler](../../app/Http/Controllers/Auth/DemoLoginController.php#L25) zwraca 404 bez konta, a reset od `d1d815e6` zgłasza jego brak jako błąd. Sprawdzić wynik z kontem i bez niego.

## Punkty sporne po review

- **F1 — odrzucona w obecnym HEAD.** Dowód z review (`ResetDemoCommand.php:24-27`) już nie pasuje: [ResetDemoCommand.php:27-33](../../app/Console/Commands/ResetDemoCommand.php#L27-L33) zwraca `FAILURE` po nieudanej przebudowie, a test porażki istnieje ([DemoModeTest.php:132](../../tests/Feature/DemoModeTest.php#L132)). Zachowanie naprawił `d1d815e6`.
- **F5.** Osiem commitów to liczba bez scaleń. Zakres `HEAD..origin/codex/commercial-delivery` obejmuje dziewięć rewizji ze scaleniem `f706d801`. Przypisanie `59754b3c` do PR #171 w [19:208](19-commercial-delivery-roadmap.md#L208) nie odpowiada rodzicom scalenia `d7b07168` (`5b64f41f`, `c485c88f`).
- **F7.** Kolejka asynchroniczna stwarza ryzyko wyścigu. [DemoMediaSeeder.php:131](../../database/seeders/DemoMediaSeeder.php#L131) zleca generowanie wariantów, a [ImportClientManifest.php:190](../../app/Actions/Import/ImportClientManifest.php#L190) wymaga gotowych wariantów w chwili odczytu. Zadanie może zdążyć, więc porażka nie jest pewna.
- **F9.** Review podaje „ok. 8 plików" do edycji przy nowym kierunku. Warunki `direction ===` są w siedmiu plikach: `quote-cta.tsx`, `home-sections.tsx`, `projects/index.tsx`, `projects/show.tsx`, `services/index.tsx`, `services/show.tsx`, `welcome.tsx`. Dodatkowo warianty `[[data-direction=…]_&]` są w ośmiu prymitywach (m.in. [card.tsx:25](../../resources/js/design-system/primitives/card.tsx#L25), [button.tsx:59](../../resources/js/design-system/primitives/button.tsx#L59), [surface.tsx:43](../../resources/js/design-system/primitives/surface.tsx#L43)). Wniosek review o braku rejestru wariantów pozostaje aktualny, ale liczba plików jest inna.
- **D3 w kodzie.** [RebuildDemoDatabase.php:14-17](../../app/Actions/Demo/RebuildDemoDatabase.php#L14-L17) powołuje się w komentarzu na decyzję właściciela z 2026-12-15 i zdejmuje zakaz komend destrukcyjnych dla jednego wywołania. W tym dokumencie D3 pozostaje otwarta do potwierdzenia przez właściciela.

## Decyzje właściciela

| Decyzja | Status | Rekomendacja | Skutek |
| --- | --- | --- | --- |
| D1 — kolejność fazy 3 | OTWARTE | Wąski fundament (PR 1–6), potem pierwszy brief, a rozszerzenia DS wynikające z briefu. | Zmienić kolejność w 19 i oznaczyć pomiary prototypów jako historyczne. |
| D2 — migracja realizacji | OTWARTE | Dodać treść i uczynić trzy pola opcjonalnymi także w tłumaczeniach. | Potrzebna zgoda na migrację i test zgodności starych rekordów. Galeria w treści pozwoli uniknąć osobnych tabel i edytorów zdjęć oraz parametrów. |
| D3 — reset na produkcji | OTWARTE | Zachować `APP_ENV=production` i dopuścić wyjątek od zakazu wyłącznie przy `APP_DEMO=true` na izolowanym demo. Alternatywą jest osobne środowisko `demo`. | Wyjątek zmienia zabezpieczenie. Błędne włączenie flagi grozi utratą danych. Wymaga osobnej zgody przed zmianą; zobacz punkt sporny „D3 w kodzie". |
| D4 — liczba instalacji | OTWARTE | Zacząć od jednej i dodawać kolejne po odbiorze projektów. | Pięć zestawów równocześnie oznacza pięć baz, pięć kont demo i pięć resetów co godzinę. |
| D5 — zdjęcia | OTWARTE | Przechowywać poza Git ze źródłem, licencją i sumą kontrolną. | Przed użyciem potwierdzić prawa i dostępność plików. Brak zdjęć ograniczy odbiór wizualny. |
| D6 — link logowania | OTWARTE | Udostępnić przełącznik widoczności w panelu. | Klient steruje widocznością linku. Zasady dostępu pozostają bez zmian. |
