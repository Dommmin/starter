# 19 — Roadmapa komercyjnego wdrażania stron na starterze

**Propozycja do niezależnego review** z 3 grudnia 2026. Dokument ustala kolejność prac i kryteria pilotażu. Akceptacja roadmapy nie jest zgodą na migracje, zmianę uprawnień, uruchomienie integracji ani wydanie produkcyjne.

## Cel i zakres

Skrócić czas od zatwierdzonego briefu do prezentacji i startu strony, utrzymać jakość publicznego UI oraz sprawdzić, czy można obniżyć cenę wejścia przy opłacalnym nakładzie pracy. Pilot obejmuje strony firmowe na jednej instancji Laravel na klienta, publiczne SSR z Inertia i React, treści w istniejącym CMS oraz powtarzalną obsługę po wydaniu. Pierwsze trzy strony mają pokazać różne kierunki wizualne i dostarczyć pomiarów do decyzji o sprzedaży.

| Dokument | Rola w tej roadmapie |
| --- | --- |
| [16 — Nowy klient w 5 dni](16-new-client-runbook.md) | Punkt odniesienia do pomiarów, ścieżka ręczna na czas pilotażu i procedura operacyjna. Automatyzacja ma zachować jego odbiory i bramki. |
| [13 — Rejestr komponentów](13-component-registry.md) | Źródło nazw, statusów i dowodów odbioru komponentów. Katalog 11 ustala zakres, ADR-019 ustala kontrakt UI. |
| [17 — Asystent AI w panelu](17-ai-admin-assistant-plan.md) | Kontrakt funkcji dla redaktorów i administratorów. Sekcja „Jak używać” oraz kod mają pierwszeństwo przed historycznymi założeniami etapów. |
| [18 — Roadmapa operacji panelu](18-panel-operations-roadmap.md) | Osobny backlog panelu. Nowe moduły wykorzystują dostępne operacje i generator. |
| [00 — Master plan](00-master-plan.md), [03 — Testy i jakość](03-testing-and-quality.md), [09 — Agenci](09-agents-skills-and-workflows.md), [10 — Deploy i operacje](10-local-environment-deployment-and-logs.md) | Architektura, progi jakości, kontrakt review i ścieżka publikacji. Indeks 00 można zaktualizować w osobnej zmianie po akceptacji. |

Plan opiera się na późniejszej analizie repozytorium i zachowuje ustalenia handlowe z wcześniejszych odpowiedzi. Dokument ma numer 19, ponieważ 18 jest zajęte na `develop`. [Rozwój startera sprzedaż stron](chatgpt-conversation://6b108d3f-c408-83eb-b396-4f3c5b5e12c1).

## Audyt stanu zastanego

Porównano `main` [d926797](https://github.com/Dommmin/starter/tree/d926797c9d59f82ba5a72eae2d2bc27f606578aa) i `develop` [5b64f41](https://github.com/Dommmin/starter/tree/5b64f41f6a3c7c88bca39badd063ee5df61f322d) z 3 grudnia 2026. **Fakt** oznacza obecność kodu, konfiguracji lub zapisu w dokumentacji na wskazanej rewizji. Poniższe ustalenia pochodzą z odczytu plików. Wyniki runtime, CI, wizualne, restore i integracje z rzeczywistymi dostawcami wymagają dowodów z fazy 0.

| Obszar | Potwierdzony fakt | Dowód i granica |
| --- | --- | --- |
| Runtime | Na `main` lockfile przypina Laravel 13.40.0, adapter PHP Inertia 3.5.2, adapter React Inertia 3.9.1 i React 19.3.1. CI i lokalny obraz używają PHP 8.5, choć deklaracja PHP w głównym manifeście Composer to `^8.3`. Jest osobny build SSR i usługa wdrożeniowa. | [composer.json](../../composer.json), [composer.lock](../../composer.lock), [package.json](../../package.json), [package-lock.json](../../package-lock.json), [CI](../../.github/workflows/ci.yml), [Dockerfile](../../docker/local/Dockerfile), [starter-ssr.service](../../deploy/systemd/starter-ssr.service). |
| CMS i dostęp | Strony, artykuły, FAQ, sekcje home, nawigacja, DAM, role i MFA, formularze i dostarczanie leadów są częścią startera. PL/EN/DE są dostępne, a aktywne języki projektu są konfigurowalne. Portfolio na home jest kompozycją sekcji. | [Runbook 16](16-new-client-runbook.md), [routing 14](14-routing-and-localization.md), [panel](../panel/README.md), [renderer sekcji home](../../resources/js/components/home/home-sections.tsx). |
| Inicjalizacja | `app:init-project` obsługuje m.in. języki, ustawienia, administratora, usuwanie nieedytowanego demo i tryb dry-run. Zapis języków do `.env` ma oddzielną ścieżkę lokalną. Nie ma opcji `--manifest` w odczytanej sygnaturze. Generator `app:make-resource --public` daje wzorzec z listą, detalem, SSR i sitemap. | [InitProjectCommand](../../app/Console/Commands/InitProjectCommand.php), [test inicjalizacji](../../tests/Feature/Console/InitProjectCommandTest.php), [MakeAdminResourceCommand](../../app/Console/Commands/MakeAdminResourceCommand.php). |
| UI publiczne | Istnieją publiczny i administracyjny showcase, typowane prymitywy, akcent, typografia, skórki i tokeny motywów. Statusy komponentów i dowody akceptacji prowadzi rejestr 13. | [Rejestr 13](13-component-registry.md), [ADR-019](05-design-system-and-frontend.md), [CSS i tokeny](../../resources/css/app.css). |
| SEO | W kodzie są SEO head z canonical, OG, Twitter i hreflang, dynamiczna sitemap z `SitemapSource`, robots, JSON-LD, przekierowania i konfiguracja weryfikacji Search Console. Na `develop` są też `llms.txt`, raport jakości treści, sprawdzanie linków wewnętrznych i import CSV przekierowań. | [SEO head](../../resources/js/design-system/primitives/seo.tsx), [sitemap](../../app/Actions/Seo/BuildSitemap.php), [robots](../../app/Http/Controllers/Seo/RobotsController.php), [llms.txt](../../app/Actions/Seo/BuildLlmsTxt.php), [raport treści](../../app/Services/Content/ContentQualityReport.php), [linki](../../app/Services/Content/InternalLinkChecker.php), [import 301](../../app/Support/Import/RedirectImport.php). |
| Konwersje | Istnieją formularze, obsługa zgód, Plausible i job webhooka leadów. Na `develop` są również konfiguracje GA4, GTM i Meta Pixel w istniejącej ścieżce zgód. Te mechanizmy stanowią podstawę wspólnego kontraktu zdarzeń i wymagają sprawdzenia, co już emitują. | [Cookie consent](../../resources/js/design-system/primitives/cookie-consent.tsx), [ustawienia marketingowe](../../app/Data/Consent/MarketingIntegrationsData.php), [zapis zgłoszenia](../../app/Actions/Contact/SubmitContactMessage.php), [webhook](../../app/Jobs/DeliverContactWebhook.php). |
| AI | Starter ma kanoniczny `AGENTS.md`, adaptery i reguły narzędzi, skille, hooki, testy konfiguracji oraz role `foundation-designer` i `foundation-reviewer`. Asystent panelowy już wspiera SEO, tłumaczenia, redakcję, alt-text i FAQ. Dokument 17 i kod opisują flagi, limity, audyt oraz osobne funkcje związane z leadami. Playbook ma ścieżkę kitu i `ai-init` oraz instalator z dry-run. Kompatybilność instalacji wymaga próby na przypiętej wersji. | [AGENTS](../../AGENTS.md), [testy AI](../../tests/ai/), [plan 17](17-ai-admin-assistant-plan.md), [AI Playbook 7172e44](https://github.com/Dommmin/ai-playbook-templates/blob/7172e44/README.md), [przykład startera w Playbooku](https://github.com/Dommmin/ai-playbook-templates/blob/7172e44/examples/starter/README.md) (wymagany dostęp do repozytorium Playbooka). |
| Release i jakość | Są Pest, Playwright, axe, PHPStan i CI. Test wydajności mierzy medianę trzech przebiegów mobilnych (zimny cache, Slow 4G, CPU ×4) z progami LCP 2,5 s i CLS 0,1. Deploy przez GitHub Actions i Deployer promuje artefakt z manifestem i sumą. Są readiness, backup/restore i starter-sync przez PR. Istnieją podglądy treści na `develop`. | [CI](../../.github/workflows/ci.yml), [perf](../../tests/e2e/perf.spec.ts), [deploy](../../.github/workflows/deploy.yml), [Deployer](../../deploy.php), [readiness](../../app/Http/Controllers/Health/ReadinessController.php), [restore](../../scripts/backup/restore.sh), [sync](../../deploy/client/starter-sync.yml), [preview treści](../../app/Actions/Content/CreateContentPreviewLink.php). Podgląd treści i środowisko preview całego wydania mają różne cykle życia. |
| Ryzyko środowiskowe | Uprawnienia wynikają z roli także w `local` (od 2026-12-22). Pozostaje ryzyko tras dostępnych tylko w `local` (dev-login loguje administratora bez hasła, podglądy design systemu). Wpis w `TODO.md` o bezwarunkowym `true` jest nieaktualny. | [User](../../app/Models/User.php), [routes/web.php](../../routes/web.php), [TODO](../../TODO.md). Zagrożenie dla preview wymaga niewłaściwej konfiguracji. Faza 5 ma dostarczyć dowód wymuszania bezpiecznego środowiska. |

## Hipotezy i decyzje do ADR

| Hipoteza | Sposób rozstrzygnięcia |
| --- | --- |
| Brief, manifest i reużywalne komponenty znacząco skrócą aktywną pracę. | Porównanie pomiarów w fazach 0 i 6 przy tym samym zakresie, z czasem poprawek i kosztami. |
| Jeden DS pozwoli uzyskać strony rozpoznawalnie różne wizualnie. | Trzy kierunki, niezależna ocena screenshotów i odbiór według rubryki. |
| Publiczne usługi, realizacje i czytelna ścieżka kontaktu są użyteczne handlowo. | Testy podróży i późniejszy pomiar kwalifikowanych leadów z rozbiciem na kanały. Demo może potwierdzić przepływ, popyt sprawdza płatny pilot. |
| Tani profil infrastruktury może obniżyć koszt prostych projektów. | Porównanie kosztu i obsługi z pełnym profilem, z zachowaniem SSR, kolejki wymaganej przez funkcje oraz gwarancji restore. |
| Odpowiedzi na aktywne zapytania i partnerstwa pozwolą sprzedać pakiety po proponowanych cenach. | 30-dniowy eksperyment sprzedażowy z rejestrem ofert, strat, czasu i kosztów. |

Poniższe tematy są **propozycjami do ADR**. Numery nadać po przeglądzie master planu. W ADR zapisać właściciela, porównane warianty, dane z prób, skutek dla starszych projektów i sposób wycofania decyzji.

| Temat | Wariant preferowany do sprawdzenia | Alternatywa i moment decyzji |
| --- | --- | --- |
| Integracja Playbooka i własność plików | Przypięty kit i selektywne przejęcie uniwersalnych fragmentów ze wspólnym źródłem instrukcji startera. | Ręczny import wybranych bloków lub pełna generacja adapterów po migracji źródła. Właściciele startera i Playbooka w fazie 1. |
| Manifest, pliki i granica zapisu | Rozszerzenie wejścia istniejącej inicjalizacji, trwałe ID treści oraz transakcja dla danych i jawne etapy dla mediów. | Osobna komenda delegująca do tego samego planera, import tylko jednorazowy lub tryb aktualizacji kontrolowanej. Właściciel aplikacji przed fazą 2. |
| Publiczny rejestr i presety | Ograniczony manifest katalogu wyprowadzany z publicznego API DS, a status i dowody odbioru w 13. | Ręczny katalog weryfikowany testem zgodności lub jawne kompozycje per projekt. Właściciel DS po porównaniu trzech koncepcji, przed zamrożeniem formatu. |
| Services i Projects | Dwa małe moduły z jawną publikacją, tłumaczeniami i selektywnie włączanymi funkcjami. | Zwykłe strony CMS z typowaną sekcją do czasu ustalenia modelu danych. Właściciel aplikacji przed migracjami w fazie 3. |
| Pomiar konwersji | Wspólny kontrakt i jeden adapter pilotażowy z istniejącą obsługą zgód, odrębna dostawa leadów. | Sam zapis zgłoszeń i ręczne raporty albo istniejący GTM jako adapter dla konkretnego klienta. Właściciel rozwiązania i osoba odpowiedzialna za prywatność w fazie 4. |
| Provisioning, preview i rejestr | Repo z historią startera, osobne środowisko, promowanie zweryfikowanego artefaktu, minimalny rejestr poza starterem. | Ręczny provisioning zgodnie z 16 lub workflow współdzielony. Właściciel operacji w fazie 5. Zmiana modelu uprawnień, profilu `lite`, hostingu lub rollbacku wymaga osobnego uzasadnienia. |

## Fazy realizacji

P0 oznacza zakres potrzebny do decyzji o pilotażu, P1 rozszerzenie po dowodzie wartości, P2 zakres zależny od potrzeb klienta. Faza 0 otwiera 1 i prace koncepcyjne 3. Faza 2 potrzebuje ustaleń z 1 i próbnego kontraktu prezentacji z 3. Faza 4 może zacząć się od audytu istniejących stron, a odbiór obejmuje już moduły z 3. Faza 5 może wcześnie sprawdzić izolację na samym starterze. Faza 6 zbiera dowody z 1–5. Faza 7 zaczyna od rozmów i ofert, a portfolio sprzedażowe i obietnice terminów zależą od wyników fazy 6.

### Wspólny zakres pomiaru Business

Baseline i każde z trzech dem obejmują identyczny pakiet. Wycena próbna obejmuje sześć podstron podstawowych (usługi, realizacje, o firmie, kontakt, prywatność, cookies), stronę główną i jawnie doliczone sześć detali katalogowych (3 usługi i 3 realizacje). Daje to 13 widoków w każdym z dwóch języków PL/EN. Oferta pilota musi osobno wykazywać koszt detali i tłumaczeń. Każda realizacja prowadzi do usługi, każda usługa do kontaktu. Pakiet zawiera 3 FAQ na home, 3 ilustracje z opisami i prawami, jeden formularz z opcjonalnym polem zakresu, jedną skrzynkę testową, jeden adapter analityki testowej zależny od zgody, metadane per język, 2 zaplanowane rundy uwag. W przebiegu ręcznym użyj stron CMS dla detali. Różnice branżowe zmieniają tekst i kompozycję. Każde odstępstwo ilościowe zapisz przed porównaniem.

**Odbiór pilota.** Wymagane są 3/3 odbiory techniczne oraz 3/3 odbiory wizualne według rubryki fazy 6. Dla każdej ukończonej demonstracji policz osobno `czas człowieka ≤ 8 h AND koszt AI ≤ 100 zł AND nieplanowane ręczne poprawki ≤ 3`. Minimum dwie demonstracje muszą uzyskać wynik prawdziwy. Brak pomiaru pozostawia wynik nierozstrzygnięty. Planowane akceptacje i poprawki liczą się do czasu człowieka. Wykonawca zapisuje każdą interwencję z przyczyną, właściciel potwierdza klasyfikację przy odbiorze. Czas koncepcji handlowej, czas oczekiwania i czas wykonania automatu mają osobne pola. Porównanie z ręcznym przebiegiem fazy 0 dotyczy dokładnie tego samego pakietu i punktu końcowego (odbiór testowy).

### Faza 0 — Baseline i mapa luk (P0)

- **Zakres.** Przypiąć SHA startera i lockfile, spisać funkcje, testy i różnice `main` / `develop`. Przejść 16 w odizolowanej kopii na jednym syntetycznym briefie Business. Zmierzyć etapy setup, treść, design, testy, staging i odbiór. Udokumentować status produkcji, indeksowania i integracji jako odrębne pomiary lub otwarte kwestie.
- **Poza zakresem.** Migracja frameworka, zmiany funkcji, pełny audyt bezpieczeństwa i ocena gotowości na podstawie samego README.
- **Zależności.** Dokumenty 03, 10, 13, 16, 17, Docker i środowisko z syntetycznymi danymi. Dostęp do testowej skrzynki i testowego hosta dla kroków operatorskich.
- **AC.** Karta baseline zawiera SHA, wersje runtime, widoczne funkcje i ręczne kroki, czasy aktywne i kalendarzowe, wyniki i linki do dowodów. Każda luka ma właściciela oraz jeden z trzech statusów (potwierdzona, do sprawdzenia lub decyzja).
- **Testy.** `make doctor`, `make check`, `make test`, `make e2e` adekwatnie do środowiska. Smoke surowego SSR, formularza z testową dostawą, zmiany języka, uprawnień, stagingu i restore. Dla każdej kontroli zapisać PASS, FAIL albo niewykonano z przyczyną.
- **Ryzyka.** Lokalna baza z danymi, rozjazd gałęzi i wcześniejsza praca nieuwzględniona w pomiarze. Użyć izolowanej bazy, jawnego SHA i jednej definicji czasu.

#### Karta baseline — przebieg 2026-12-03 (częściowy)

Dowody: `storage/app/private/commercial-19-evidence/` w klonie wdrożeniowym (poza Git). Czasy to czas wykonania poleceń, nie czas pracy człowieka.

| Pole | Wartość |
|---|---|
| SHA | `develop` [5b64f41](https://github.com/Dommmin/starter/tree/5b64f41f6a3c7c88bca39badd063ee5df61f322d), izolowany klon i osobny projekt Compose `commercial-baseline-5b64f41` |
| Runtime | PHP 8.5.13, Laravel 13.40.0, Node 24.23.0, MySQL 8.4.11 (Docker, aarch64) |
| Zakres | Syntetyczny brief Business PL/EN (domyślny PL), dane demo z `make init-project` |
| Czas człowieka | **Niezmierzony.** Przebieg prowadził agent, więc karta nie rozstrzyga reguły odbioru |

| Kontrola | Wynik | Czas wykonania |
|---|---|---|
| `make setup`, `make doctor` | PASS | nie mierzono |
| `make test` | PASS, 1505 testów | 51 s |
| `make check` | PASS | 97 s |
| `make e2e` (pierwszy przebieg) | FAIL: 2 testy logowania, 13 nieuruchomionych | 167 s |
| `make e2e` po poprawce `compose.e2e.yaml` | PASS, 15/15 | 1,7 min |
| `make backup` + `make restore-drill` | PASS: 36 tabel, 467 wierszy, 164 pliki | 3,2 s restore |
| Formularz z testową dostawą (Mailpit) | PASS: 1 wiadomość ze znacznikiem `FORMA-BASE-19` | — |
| Surowy SSR, sitemap, robots | PASS na buildzie SSR klonu wdrożeniowego (title, H1, canonical, hreflang w HTML); w trybie `local` HTML nie ma treści (oczekiwane) | — |
| Audyt `app:seo-audit` (klon wdrożeniowy, SSR, 98 stron) | 2 blokady `hreflang_return` (kolizja slugu `services`, poprawiona w seederze), 57 ostrzeżeń | — |
| Staging, produkcja, Search Console | Niewykonano: brak testowego hosta i decyzji operatora | — |

| Luka | Właściciel | Status |
|---|---|---|
| Pakiet E2E zakładał angielski język domyślny i padał na projekcie z `--default-locale=pl` | starter | potwierdzona, poprawiona |
| Strona CMS demo `services` przykryta trasą katalogu `/services` | starter | potwierdzona, poprawiona |
| Logowanie i reset hasła bez `noindex`, canonical i opisu (ostrzeżenia audytu) | starter | do sprawdzenia |
| 29 stron demo w sitemapie bez linku wejściowego | treść demo | do sprawdzenia |
| Pomiar czasu człowieka dla etapów 16 | właściciel | decyzja: kto i kiedy przechodzi runbook z zegarem |
| Krok staging/restore na hoście testowym | operator | decyzja |

### Faza 1 — AI Playbook w rzeczywistym starterze (P0)

- **Zakres.** Sporządzić macierz właścicieli `AGENTS.md`, `.ai/rules`, `.agents/skills`, kopii w `.claude/skills`, adapterów i agentów, hooków, Boost, CI i testów AI. Playbook odpowiada za uniwersalny SDLC, ewaluację i koszt. Starter za architekturę, DS i bramki. Projekt klienta za brief, branding i zaakceptowane treści. Przypiąć wersję kitu, obejrzeć raport dry-run i wypróbować zgodę tylko na uzasadnione zmiany w kopii startera. Wynik Playbooka to brief, propozycja art direction i dane do manifestu. Asystent panelowy zachowuje kontrakt z 17 i osobne limity.
- **Poza zakresem.** Drugi równoległy zestaw reguł, podmiana Boost lub hooków, automatyczny upgrade Playbooka w instalacjach klientów oraz własny orkiestrator agentów.
- **Zależności.** Baseline, dokładna wersja Playbooka i decyzja o źródle plików. W P0 wykorzystać istniejące mechanizmy dla discovery/research, art direction/copy, manifestu oraz review/launch. Osobne skille `website-seo`, `website-maintenance` i kolejne wydzielać po udokumentowanym powtórzeniu pracy.
- **AC.** Instalacja na rzeczywistym starterze daje porównywalny raport dodanych, wspólnych i zachowanych plików oraz konfliktów ze wskazaniem właściciela. Drugie uruchomienie na tej samej wersji daje pusty diff. Konflikt w instrukcjach albo hookach blokuje akceptację. Dowód działania zawiera syntetyczny brief, wynik walidacji i osobne limity kosztu, czasu i prób.
- **Testy.** Testy dostarczone z przypiętą wersją Playbooka, `python3 -m unittest discover -s tests/ai`, diff przed i po instalacji, ponowna instalacja po lokalnej modyfikacji i po odświeżeniu Boost. W dostępnych klientach potwierdzić odczyt właściwych instrukcji i zakres narzędzi reviewera.
- **Ryzyka.** Nadpisanie plików, sprzeczne instrukcje, rozjazd hooków i przekazanie danych do modelu. Minimalny diff, syntetyczny materiał, brak sekretów i jawny raport z instalacji. Budżet pilotażu przewiduje najwyżej dwie automatyczne próby naprawy etapu, potem decyzję człowieka.

### Faza 2 — Client Manifest Importer (P0)

- **Zakres.** Zatwierdzony brief prowadzi do wersjonowanego manifestu `version: 1` i plików treści. Kontrakt obejmuje firmę, języki, wybrany preset, ustawienia publiczne, odwołania do stron, home, FAQ, nawigacji, artykułów i mediów, flagi, canonical origin oraz bezpieczny stan SEO. Services i Projects dołączyć po uzgodnieniu kontraktu w fazie 3. Po implementacji preferowanym wejściem zgodnym z 16 jest `make init-project ARGS='--manifest=client.yaml --dry-run'`.
- **Zakres zapisu.** Rozdzielić `validate → plan → apply → report`. Przed zapisem walidować wersję, klucze i typy, locale, slugi z rezerwacjami, referencje oraz ścieżki ograniczone do katalogu paczki. Dry-run generuje plan z błędami i bez skutków w bazie, storage, kolejce, mailu i `.env`. Apply korzysta z istniejących Actions, DTO, reguł walidacji i DAM, ponownie sprawdza rewizję planu i blokuje równoległy import tego projektu. Identyczność wyznacza stabilne ID źródłowe z locale i zapis ostatniej importowanej wersji. Niezależne poprawki człowieka dają konflikt na poziomie rekordu lub pola, bez cichego nadpisania. Raport pokazuje create, update, unchanged, conflict i error.
- **Granice odtwarzania.** Aktualizacje danych są transakcyjne w ustalonej grupie. Media przechodzą procedurę DAM, a skutki poza transakcją mają jawne statusy, klucze deduplikacji, bezpieczne sprzątanie i możliwość wznowienia. Referencje wskazują wyłącznie zaakceptowane media. Import zapisuje szkice lub treści już jawnie zaakceptowane według ADR. Usuwanie demo ma osobny krok z istniejącą regułą ochrony edycji.
- **Poza zakresem.** Dowolne komendy, HTML lub CSS wygenerowane przez model, pobieranie dowolnych URL, sekrety i konta produkcyjne w manifeście, usuwanie rekordów na podstawie ich braku w pliku oraz migracja treści dowolnego CMS.
- **Zależności.** Inicjalizacja, wzorce istniejącego importu CSV, Actions, DAM, i18n, ADR manifestu i reprezentatywna paczka danych.
- **AC.** Poprawna paczka z PL/EN tworzy pełny projekt do odbioru. Dry-run nie zmienia stanu. Drugie apply jest no-op. Konflikt zatrzymuje nadpisanie. Niewłaściwe media lub awaria w połowie dają raport i powtarzalne wznowienie. Po kroku usuwania demo automat wskazuje pozostałe rekordy do decyzji, a odbiór potwierdza brak demo na publicznej stronie.
- **Testy.** W Pest objąć starszy sposób wywołania oraz braki, nieznane klucze, błędne locale, kolizja slugów i odwołań, odmowa dostępu poza paczką, dry-run, ponowny i równoległy import, ręczna edycja, przerwanie między etapami i ponowne wykonanie. Integracja na docelowej rodzinie DB oraz test stanów mediów z istniejącymi regułami DAM.
- **Ryzyka.** Utrata edycji i osierocone pliki. Kontrolę wersji, stan kroków i sposób odzyskiwania udokumentować przed uruchomieniem apply na pilocie.

Próbka wejścia do ADR manifestu. Ścieżki są względne wobec paczki, adres `example.com` jest fikcyjny, a publikacja i dane odbiorców leadów są uzgadniane osobno.

```yaml
version: 1
business:
  name: Forma Studio
  industry: architecture
  city: Łódź
localization:
  default: pl
  enabled: [pl, en]
design:
  preset: editorial
content:
  homepage: content/home.json
  pages: content/pages/
  faq: content/faq.json
  navigation: content/navigation.json
  media: assets/
features:
  contactForms: true
  registration: false
seo:
  indexable: false
  canonicalOrigin: https://example.com
```

### Faza 3 — Public design i moduły Services / Projects (P0)

- **Zakres designu.** Panel używa obecnego API DS. Publiczne kompozycje mają zatwierdzone presety **Editorial**, **Industrial** i **Professional**. **Lifestyle** to kandydat P1. Preset ustala typografię, proporcje i źródła zdjęć, szerokości, rytm sekcji, kształty, hierarchię CTA oraz dopuszczalny ruch. Przygotować trzy kompletne koncepcje przed wydzieleniem wspólnych wariantów. Zacząć od hero, układów usług, galerii, case study, zestawu zaufania i wariantów nagłówka/stopki, używając istniejących komponentów gdzie pozwala ich kontrakt. Maszynowo czytelny katalog ma jawne klucze wariantów, props, sloty, stany, wymagania dla mediów/locale i powiązanie ze screenshotami. Akceptacja i statusy pozostają w 13. Każde rozszerzenie API przechodzi ADR-019.
- **Zakres modułów.** Services obejmuje tytuł, lokalizowany slug, zajawkę, zakres i treść, media, CTA oraz powiązane realizacje. Projects opisuje problem, zakres prac, rozwiązanie, udokumentowany rezultat, galerię z alt-text i powiązane usługi. Modele mają jawne statusy, kolejność i per-locale dane SEO. Użyć wzorca generatora i sprawdzonych operacji panelu. Lista i detal mają nazwane trasy, SSR, canonical, hreflang, sitemap i przekierowania po zmianie sluga. Szkice, wyłączony moduł i brak tłumaczenia stosują kontrakt 14. Publikacja i podgląd są chronione istniejącymi wzorcami policies.
- **Poza zakresem.** Redesign panelu, drag-and-drop builder, dowolny CSS per klient, kopie istniejących stron. Testimonials, Locations, Team, Pricing, Before/After i kalkulatory to P1 po dowodzie, integracje booking/newsletter, CRM i zaawansowany ruch to P2, z uwzględnieniem tego, co już istnieje na docelowej gałęzi.
- **Zależności.** Rejestr 13, katalog 11, ADR-019, wybór danych i zakresu migracji, prawa do fontów i materiałów, dwa uzasadnione użycia każdego nowego wariantu.
- **AC.** Trzy koncepcje rozróżnia kompozycja i typografia. Wszystkie publiczne ekrany używają zatwierdzonego API. Oba moduły dają redaktorowi obsługiwany proces szkic–publikacja, indeksowalne strony tylko dla dostępnych wersji i poprawne linkowanie do kontaktu. Katalog odrzuca nieznane kombinacje, aktualizacja dostarcza screenshoty i wpis do 13.
- **Testy.** `ui-contract`, typy, Vitest i Playwright/axe w light/dark, RWD 360/768/1440, klawiatura i reduced motion. Surowy HTML SSR oraz brak błędów hydratacji. Pest dla autoryzacji, publikacji, zmiany sluga, braku locale, sitemap i wyłączenia modułu. Długie nagłówki, brak zdjęcia i pusta lista mają jawne stany. Odbiór wizualny człowieka z tym samym zestawem tras dla trzech kierunków.
- **Ryzyka.** Duplikacja wariantów, przeciążenie hero, nadmiar treści i utrata prostoty edycji. Ograniczyć katalog do rzeczywiście użytych kompozycji, zmierzyć budżet wydajności i potwierdzić workflow z perspektywy redaktora.

### Faza 4 — SEO, GEO i mierzenie konwersji (P0/P1)

- **Zakres SEO P0.** Rozszerzyć istniejący SEO head, kontrolę jakości i `SitemapSource`. Zweryfikować lukę dla niezależnego tytułu SEO i przewidzieć fallback do tytułu treści. Crawler witryny uruchamiany dla zatwierdzonego originu łączy sitemap z osiągalnymi linkami. Sprawdza status, łańcuchy 301, uszkodzone i osierocone URL, title/description i duplikaty, canonical, wzajemny hreflang i x-default, JSON-LD, robots i `noindex`, zasoby oraz widoczność treści w HTML SSR. Raport ma URL, dowód, oczekiwany stan środowiska i wskazanie blokady startu. Po starcie zweryfikować Search Console, zgłosić sitemap i monitorować indeksację po wydaniu.
- **Zakres GEO i SEO P1.** Dla każdej branży jedna mapa intencji, usług i uzasadnionych lokalizacji, krótkie odpowiedzi w widocznym HTML, spójne dane firmy (nazwa, adres, telefon), potwierdzone kwalifikacje, zdjęcia oraz opis realizacji z dowodami. Dane strukturalne, w tym odpowiedni typ LocalBusiness, muszą odpowiadać treści widocznej na stronie. Sprawdzić istniejące `llms.txt` i politykę botów na `develop`. Efekt GEO mierzyć eksperymentalnie na stałym zestawie zapytań z rejestrem daty, języka, źródeł i cytowanych URL. P1 obejmuje także podgląd wyniku i checklistę edytora, narzędzia mapowania starych URL do istniejącego importu 301, ręczne raporty Search Console przed automatyzacją API, terenowe CWV i ocenę przydatności IndexNow. Status indeksowania raportować osobno od technicznej indeksowalności. [Google Search Central — funkcje generatywne](https://developers.google.com/search/docs/fundamentals/ai-optimization-guide), [treści tworzone z AI](https://developers.google.com/search/docs/fundamentals/using-gen-ai-content), [Core Web Vitals](https://web.dev/articles/vitals).
- **Zakres konwersji.** Zdefiniować `contact_form_submitted`, `quote_requested`, `phone_clicked`, `email_clicked`, `booking_started`, `booking_completed`, `whatsapp_clicked`. P0 obejmuje kontakt, wycenę i kliknięcia tel/mail. Zapis zgłoszenia potwierdzony przez backend emituje jedno zdarzenie według rodzaju formularza. Zdarzenie zakończenia rezerwacji wymaga wiarygodnego potwierdzenia integracji. Kontrakt dopuszcza wyłącznie jawne pola, np. typ i techniczny kod formularza, locale, bezpieczny identyfikator zdarzenia i dozwolone źródło kampanii. Wykorzystać Plausible jako pierwszy adapter do oceny, a istniejące GA4, GTM i Meta rozwijać w konfiguracjach z potwierdzoną potrzebą. Google Ads opcjonalnie po walidacji. Webhook CRM realizuje niezależne dostarczanie leadów.
- **Poza zakresem.** Nowy silnik SEO, monitoring wszystkich fraz, własny zamiennik narzędzi SEO, masowa publikacja treści, gwarancje indeksowania, rankingu i cytowań. Przekazywanie treści formularzy, danych kontaktowych, identyfikatorów użytkowników lub pełnych query stringów do analityki wykracza poza kontrakt pilota.
- **Zależności.** SEO, istniejące redirects, monitoring i consent, określone hosty, publikacja modułów, decyzja o dostawcy, konfiguracja zgód i badanie istniejących emisji.
- **AC.** Każda indeksowalna trasa z paczki testowej ma oczekiwane SSR/metadane, sitemap i link wejściowy. Przekierowania rozwiązują mapę migracji, a szkice i preview są wykluczone. Pełny przebieg daje raport blokad i odtwarzalny test po deployu. Poprawnie zapisane zgłoszenie daje maksymalnie jedno zdarzenie do aktywnego adaptera, jeżeli właściwy stan zgody na to pozwala. Błąd formularza, ponowienie, cofnięcie zgody i awaria dostawcy nie generują fałszywych konwersji ani nie blokują leadu.
- **Testy.** Fixtures SEO z poprawnymi i niepoprawnymi wariantami, surowy HTML, Sitemap/Robots Pest, linki w kilku locale, testy zgody dla odmowy, akceptacji i cofnięcia, duplikacji przez ponowienie/nawigację i awarii adaptera. Integracje testować na danych syntetycznych. Lab LCP/CLS według istniejącego progu. W terenie, gdy są dane, osobno śledzić mobilne p75 LCP ≤ 2,5 s, INP ≤ 200 ms i CLS ≤ 0,1.
- **Ryzyka.** Błędne canonical lub dziedziczone `noindex`, podwójne zliczanie GA4 i GTM, słaba atrybucja, wyciek danych przez parametry URL i rozbieżne dane firmy. Jedno źródło metadanych i zgód, allowlista pól, oddzielne raporty danych testowych i rzeczywistych.

### Faza 5 — Provisioning, preview, launch, bezpieczeństwo i utrzymanie (P0/P1)

- **Zakres.** Opakować kroki 16 w jeden kontrolowany proces. Autoryzowany operator zakłada prywatne repo z historią startera i przypina SHA/wersję, uruchamia setup i import, wystawia identyfikowalny preview z CI, screenshotami i raportem. Wznowienie kontynuuje istniejące repo i środowisko. Preview ma osobne dane, storage, kolejkę, klucze, domenę, dostawców testowych i termin wygaszenia. Dostęp ogranicza osobna bramka, a `X-Robots-Tag: noindex` lub odpowiedni meta stanowią zabezpieczenie indeksowania. `APP_ENV` nie może być `local`, debug jest wyłączony, trasy i możliwości lokalne są niedostępne. Ustalić osobny zakres ADR dla ewentualnego jawnego i domyślnie wyłączonego bypassu lokalnego.
- **Launch gates.** Zatwierdzony UAT klienta i treści prawne, dane kontaktowe i prawa do materiałów, CI i test E2E, smoke SSR i readiness, dowód próbnego dostarczenia leadu, DNS/SSL, brak konfiguracji demo, role/MFA, gotowy monitoring, backup i restore. Operator zatwierdza wydanie i migracje dla konkretnego SHA oraz sumy artefaktu. Staging i produkcja używają tego samego zweryfikowanego archiwum. Po wdrożeniu sprawdzić publiczny status, canonical, robots/noindex, sitemap, redirecty, lead, kolejkę i alerty. Błąd bramki zatrzymuje etap, a diagnostyka i przywrócenie używają istniejącej ścieżki Deployer zgodnie z ADR-022. Migracje wymagają kompatybilności starego kodu i jawnego planu danych.
- **Utrzymanie.** Prywatny rejestr według Q10 zawiera operatora, repo, domenę, wersje startera/danych, datę publikacji, profil infrastruktury, monitor oraz terminy ostatniego backupu, potwierdzonego restore i aktualizacji. Ustalić z klientem zakres zgłoszeń, retencję, RPO/RTO, dostęp i procedurę wyjścia. Zaplanować offsite backup, test odtworzenia przed pierwszym startem i proponowany drill kwartalny, monitoring certyfikatu, readiness, błędów, kolejki i dostaw leadów. Starter-sync publikuje PR do oceny człowieka. Raport miesięczny pokazuje dostępność, aktualizacje, awarie i metryki uzgodnione dla pakietu.
- **Poza zakresem.** Samodzielna produkcja lub rollback przez AI, współdzielone dane klientów, dostęp agenta do produkcyjnego SSH, DNS i sekretów, zastępowanie Deployer, SaaS multi-tenant. Profil `lite` to P1 po porównaniu kosztu i przejściu tych samych bramek. Utrzymać procedurę ręczną z 16 podczas pilotażu.
- **Zależności.** Rozdziały 02, 06, 10, 16; istniejące deploy i starter-sync; operator hostingu; mechanizmy zatwierdzania dostępne dla danego repo; uzgodnione zakresy danych i dostępów.
- **AC.** Dwukrotne wznowienie tworzy jedno repo i jedno środowisko. Preview ma kontrolowany dostęp, poprawne wygaszanie i brak realnej wysyłki. Krok launch można przeprowadzić tylko po dowodach i zgodzie przypiętej do artefaktu. Rejestr zawiera wynik restore z czasem, ownerem i wersją. Wzorcowy PR sync zachowuje dane projektu i wymaga review.
- **Testy.** Na środowisku testowym sprawdzić wznowienie provisioningu, odmowę dostępu, odrzucenie niewłaściwej konfiguracji i artefaktu, wygaszenie preview, kanał alertów i dostawę testowego leadu. Osobno przećwiczyć odzyskanie kodu według runbooka i restore danych. Zweryfikować uprawnienia tożsamości i brak sekretów w logach. [Google Search Central — działanie noindex](https://developers.google.com/search/docs/crawling-indexing/block-indexing).
- **Ryzyka.** Pomylenie hosta lub dostawcy, niezgodna migracja, rejestr z danymi klientów, rozjazd aktualizacji wielu instalacji. Wymagać identyfikacji celu przed akcją, minimalnych zakresów uprawnień i logu operacji.

### Faza 6 — Walidacja trzech demonstracji (P0)

- **Zakres.** Zbudować trzy kompletne, fikcyjne projekty z jednego przypiętego SHA startera i wydania Playbooka. Każdy ma wersjonowany brief, manifest, media z prawami do użycia, domkniętą ścieżkę konwersji, preview i zestaw dowodów. Pierwszą koncepcję z fazy 3 można dopracować do jednego z demonstratorów, zapisując jej faktyczny czas.
- **Poza zakresem.** Wymyślone wyniki rzeczywistych firm, opinie pozorujące dane klientów i wykorzystywanie ruchu testowego jako danych sprzedażowych.
- **Zależności.** Baseline z fazy 0, P0 z faz 1–5 i reviewer wizualny. Do publikacji własnego portfolio użyć materiałów jawnie oznaczonych jako demonstracje.
- **AC.** Wszystkie trzy przechodzą bramki techniczne i ocenę wizualną z poniższego protokołu. Co najmniej dwa projekty mieszczą się jednocześnie w 8 h aktywnej pracy, 100 zł kosztu AI i 3 nieplanowanych interwencjach na demonstrację. Każde przekroczenie ma pomiar i przyczynę. Porównanie z fazą 0 obejmuje wszystkie trzy projekty w tym samym zakresie Business. Decyzję go/no-go zapisuje właściciel po przeglądzie dowodów.
- **Testy.** Dla każdego demo czysty import, powtórny import, benchmark i odbiór. Dla jednego wznowienie po przerwaniu. Dla jednego cała ścieżka staging → próba startu → odbiór operacyjny w środowisku testowym. W każdym wariancie sprawdzić także skrajne przypadki treści i poprawne zdarzenia.
- **Ryzyka.** Jednorazowe poprawki bez zapisu kosztu, różny zakres i ocenianie po znajomości branży. Ten sam formularz pomiaru, stałe szerokości screenshotów, niezależna ocena w losowej kolejności.

| Demo | Kierunek i zawartość | Dowód unikalny |
| --- | --- | --- |
| Forma Studio — architektura wnętrz | Editorial, duże zdjęcia i układ magazynowy, PL/EN, min. 3 usługi i 3 realizacje, kontakt. | Lokalizowane slugi, wzajemny hreflang i przejście realizacja → usługa → kontakt. |
| Pion Instalacje — firma wykonawcza | Industrial, gęstszy układ, kontrastowe CTA wyceny, obszar działania i min. 3 udokumentowane realizacje na fikcyjnych danych. | Formularz wyceny z polami dodatkowymi, testowa dostawa i dokładnie jedno zdarzenie po zapisie. |
| Sygnał Doradztwo — usługi B2B | Professional, czytelna typografia i układ oparty na procesie, min. 3 usługi i 3 fikcyjne case studies, FAQ i konsultacja. | Czytelne CTA na mobile, działający fallback bez mediów, wznowienie importu z zachowaniem ręcznej edycji. |

Każda karta pomiaru zawiera SHA, wersję Playbooka, zakres, URL preview i zestaw screenshotów. Rejestrować czas aktywny per etap, czas oczekiwania, liczbę ręcznych interwencji po zaakceptowaniu briefu wraz z przyczyną, próby automatyczne, tokeny wejścia/wyjścia, koszty AI według dostawcy, bezpośrednie koszty hostingu/licencji i dowody testów. Interwencja oznacza niedokumentowane obejście lub ręczną naprawę wymaganą do przejścia etapu. Przewidziana akceptacja nadal liczy się do czasu aktywnego.

Rubryka wizualna 1–5 dla typografii i hierarchii, kompozycji, obrazów i spójności marki, RWD/czytelności oraz ścieżki kontaktu. Wymagana jest średnia ≥ 4 i co najmniej 3 w każdej kategorii. Każdy projekt różni się od pozostałych przynajmniej w trzech obszarach ocenianych spośród kompozycji, typografii, fotografii, rytmu i wzorca nawigacji. Zestaw tras to home, usługi, detal usługi, realizacja i kontakt w 360/768/1440 oraz oba motywy tam, gdzie wspiera je projekt. Review człowieka po obejrzeniu działającej strony.

#### Karta pomiaru — Forma Studio (2026-12-04, częściowa)

- **Zakres i SHA.** Branch `codex/commercial-delivery`, PR #171, ostatni commit `59754b3`. Bez nowej migracji: tłumaczenia usług i realizacji, seeder `FormaStudioSeeder` (PL domyślny + EN, 3 usługi, 3 realizacje, kontakt), kierunek `APP_DIRECTION=editorial`.
- **Dowód unikalny.** Lokalizowane slugi (np. `kamienica-na-piotrkowskiej` / `piotrkowska-tenement`), wzajemny hreflang (pl, en, x-default) na detalach, ścieżka realizacja → usługi → przycisk kontaktu, home z wybranymi realizacjami (linki w tej samej karcie).
- **Kontrole.** Pest 1614, Vitest 530, PHPStan, lint i `ui-contract` zielone przy ostatnich zmianach. CI po scaleniu zależności z `develop` niesprawdzone.
- **Rubryka (foundation-designer, 2 rundy, limit wyczerpany).** Średnia ≈ 3,5, minimum 3: poniżej progu (średnia ≥ 4). Kierunek różni się od Industrial i Professional w ≥ 3 obszarach. Blokery: placeholdery zamiast zdjęć (decyzja właściciela o źródłach i prawach); sekcja realizacji na home dodana po krytyce i nie oceniona ponownie.
- **Uwagi otwarte (do człowieka).** Ikony ↗ w menu (brak typu pozycji „lista usług/realizacji”, decyzja produktowa), niski kontrast opisów muted (do pomiaru), wąski przycisk wysyłki formularza, niesprawdzone EN/mobile 375 i 320/motyw jasny, brak rzeczywistych zdjęć.
- **Czas człowieka i koszt AI.** **Niezmierzone** (pracę prowadził agent, brak zegara). Wynik reguły odbioru (≤ 8 h, ≤ 100 zł, ≤ 3 interwencje) pozostaje nierozstrzygnięty.
- **Interwencje.** Zapis nasion bazy wykonuje człowiek (hook blokuje `db:seed`); poza tym brak nieudokumentowanych obejść.

#### Karta pomiaru — Pion Instalacje (2026-12-04, częściowa)

- **Zakres i SHA.** Branch `codex/commercial-delivery`, PR #171. Bez nowej migracji: formularz `quote` z `ContactFormSeeder` (pola dodatkowe: budżet, termin, zgoda na telefon), seeder `PionInstalacjeSeeder` (PL domyślny + EN, 3 usługi, 4 realizacje, blok obszaru działania), kierunek `APP_DIRECTION=industrial`.
- **Dowód unikalny.** Zgłoszenie formularza `quote` zapisuje dokładnie jedną wiadomość z polami dodatkowymi i flashuje jedno zdarzenie `quote_requested` (pozostałe formularze nadal `contact_form_submitted`). Test Pest obejmuje ponowienie i odrzucenie; w przeglądarce zapis sprawdzony, zdarzenia Plausible nie (wymaga zgody analitycznej).
- **Kontrole.** Pest 1623 zielone, PHPStan i Pint czyste. Vitest i `ui-contract` bez zmian po stronie JS (nie dotykano).
- **Rubryka (2 rundy: foundation-designer, potem opencode/minimax-m4).** Runda 1: 3,4 (4/3/2/4/4). Runda 2: 3,8 (typografia 4, kompozycja 4, obrazy 3, RWD 4, kontakt 4): poniżej progu 4, minimum 3 spełnione. Limit rund wyczerpany. Różnice względem Editorial i Professional wyprowadzone z definicji presetów, nie ze screenshotów tamtych demo.
- **Uwagi otwarte (do człowieka).** Placeholdery bez zdjęć (źródła i prawa), grafit i stal wyglądają tak samo w bento, telefon w hero jako zwykły tekst bez linku `tel:`, pusta prawa dolna ćwiartka hero (prymityw), pływający `BackToTop` konkuruje z przyciskiem formularza, tekst 14 px na mobile, ikony ↗ w menu, na `/projects` cztery karty w trzech kolumnach zostawiają jedną osieroconą. Nieocenione: 768, mobile home, EN, motyw jasny, usługi, stopka, focus.
- **Czas człowieka i koszt AI.** **Niezmierzone**; wynik reguły odbioru nierozstrzygnięty.
- **Interwencje.** Zasiewanie bazy (media i seeder) wykonuje człowiek; opencode wymagał przeniesienia jego bazy `~/.local/share/opencode` (usterka narzędzia, nie projektu).

#### Karta pomiaru — Sygnał Doradztwo (2026-12-05, częściowa)

- **Zakres i SHA.** Branch `codex/commercial-delivery`, PR #171. Bez nowej migracji: paczka `database/seeders/packages/sygnal-doradztwo/client.yaml` importowana przez `ImportClientManifest`, seeder `SygnalDoradztwoSeeder` (PL domyślny + EN, 3 usługi, 4 case studies, 10 FAQ, formularz `consultation` z polami temat i wielkość firmy, sekcja procesu), kierunek `APP_DIRECTION=professional`, bez żadnych obrazów (test fallbacku bez mediów).
- **Dowód unikalny.** Zgłoszenie formularza `consultation` zapisuje jedną wiadomość z polami dodatkowymi i flashuje `contact_form_submitted` z `form: consultation`. Seeder jest idempotentny, zachowuje ręcznie edytowany rekord i wyłącza FAQ spoza paczki.
- **Kontrole.** Pest 1632 zielone (przy pełnym przebiegu dwa razy padły `AssistantMediaAltTextTest`, osobno przechodzą; przyczyna nieznana), PHPStan i Pint czyste.
- **Rubryka (2 rundy, dwóch różnych oceniających).** Runda 1 (opencode/minimax-m4): 3,8. Runda 2 (foundation-designer, bo opencode zwrócił „API key expired”): 3,0 (typografia 4, kompozycja 3, obrazy 3, RWD 2, kontakt 3), poniżej progu. Oceny nie są w pełni porównywalne (inny model). Ocena RWD 2 wynikała z zrzutu headless Chrome 360 px, który ucina treść (minimalna szerokość okna); sprawdzenie w prawdziwym viewporcie 360 px: `scrollWidth` 360, nagłówek mieści się (16–344 px), przycisk menu obecny. Nie zmieniałem oceny samodzielnie; wymaga decyzji człowieka albo nowego zrzutu poprawną metodą. Limit rund wyczerpany.
- **Poprawka po rundzie 2.** Kafelki case studies pokazują wynik („Wynik:”/„Result:”) zamiast problemu; test pilnuje prefiksu. Bez nowej rundy oceny (limit wyczerpany).
- **Uwagi otwarte (do człowieka).** Kafelki bez osobnego linku „Czytaj” (link w tytule; przycisk to zmiana DS), brak osobnej sekcji usług na home przed case studies, pusta lewa kolumna procesu, hero wyśrodkowane i generyczne, na `/projects` cztery karty w trzech kolumnach zostawiają jedną osieroconą, kontrast tekstu pomocniczego, ikony ↗ w menu, `BackToTop`, 14 px na mobile. Zrzuty rundy 2 pokazywały UI po angielsku przy treści po polsku (nie zbadane, możliwy artefakt ustawień językowych Chrome). Nieocenione: 768, motyw jasny, EN w pełni, szczegóły usług i case studies, stopka, focus, wysłanie formularza z przeglądarki.
- **Czas człowieka i koszt AI.** **Niezmierzone**; wynik reguły odbioru nierozstrzygnięty.
- **Interwencje.** Zasiewanie bazy wykonuje człowiek (hook blokuje `db:seed`); klucz opencode wygasł w trakcie rundy 2.

### Faza 7 — Go-to-market i płatny pilotaż (P0/P1)

- **Zakres.** Własna strona agencyjna na starterze z portfolio demonstracji, widełkami, przykładem odbioru i wezwaniem do krótkiej rozmowy. Zacząć od firm wykonawczych oraz architektury/wnętrz. Oferta łączy pokaz efektu na mobile, jasny zakres, techniczne SEO i możliwość pomiaru zapytań. Po aktywnym zapytaniu lub poleceniu przeprowadzić krótką diagnozę i kwalifikację budżetu, zakresu i decydenta. Po ewentualnym preview przedstawić pisemną ofertę, podpisać umowę i pobrać zaliczkę. Realizację zamyka odbiór i uzgodnienie utrzymania.
- **Eksperyment.** W tygodniu 1 opublikować portfolio i stronę oferty, wybrać dwa kanały i przygotować szablon wyceny. W tygodniach 2–4 odpowiadać na aktywne zlecenia (np. Useme lub grupy dopuszczające oferty, cel do pięciu dopasowanych odpowiedzi w dzień roboczy przy podaży) oraz inicjować partnerstwa z grafikami, fotografami i agencjami na podstawie poleceń lub zaproszeń do kontaktu. Przy każdym zapytaniu zapisać źródło, problem, budżet, status i koszt czasu. Przejrzeć wyniki raz w tygodniu. LinkedIn i treści branżowe wesprą portfolio po pierwszej fali. Płatne kampanie dopiero po potwierdzeniu oferty i kosztu pozyskania.
- **Narzędzia agencji.** Zacząć od ręcznego mini-audytu uzgodnionej witryny, prostego kalkulatora ceny i szkicu propozycji. Spersonalizowane preview przygotować dla zakwalifikowanych leadów z limitem aktywnej pracy. Publiczny audytor, generator preview i kalkulator pozostają poza dystrybucją startera. Przed automatyzacją audytora ustalić skuteczną izolację połączeń, limit ruchu, ograniczenia adresów i zasady retencji. Przed ofertą policzyć koszty integracji, treści, języków, licencji, komunikacji i ryzyka poprawek.
- **Poza zakresem.** Publiczne przyjmowanie dowolnych adresów bez kontroli, automatyczna wysyłka ofert, spam, generalizacja wniosków z 3 fikcyjnych stron oraz gwarancja pozycji lub liczby zapytań.
- **Zależności.** Dowody jakości z fazy 6, sprawny formularz własnej witryny, zdolność obsługi 10–15 h tygodniowo, zatwierdzone warunki sprzedażowe i utrzymaniowe.
- **AC.** Klient może obejrzeć trzy opisane demonstracje, poznać zakres i cenę wejścia oraz wysłać zgłoszenie. Po 30 dniach raport pokazuje wolumen i koszt kanałów, rozmowy, oferty, płatne realizacje, powody odrzuceń i decyzję o kontynuacji.
- **Testy.** Ścieżka odwiedzający → kontakt/wycena → testowe zgłoszenie → wpis bez duplikatów → oferta w odpowiadającym pakiecie. Przejrzeć ręcznie dwie oferty, wariant poza pakietem i jedno przekazanie projektu do obsługi.
- **Ryzyka.** Preview dla niekwalifikowanych leadów, zbyt szeroki zakres, niewystarczająca marża i sprzedaż czasu na utrzymanie bez limitu. Zgody na etap, jawny limit poprawek i stawki za dodatkowy zakres ustalić przed zaliczką.

## Ceny pilotażowe i KPI

Ceny to hipotezy netto z wcześniejszej tabeli rozmowy, w której pakiet wejściowy nazywał się Starter. Użyto późniejszej nazwy Landing. Widok interaktywnego kalkulatora nie udostępniał tabeli kwot w podglądzie rozmowy. Poniższe liczby traktować jako punkt startowy eksperymentu, a nie aktualny benchmark rynkowy.

| Pakiet | Cena netto | Zakres | Docelowa aktywna realizacja po stabilizacji |
| --- | ---: | --- | ---: |
| Landing | 2 490 zł | 1 strona, indywidualny kierunek, techniczne SEO, kontakt i podstawowy pomiar, 1 runda poprawek. Panel klienta poza pakietem. | 3–5 h |
| Business | 4 490 zł | Do 6 podstron, techniczne i lokalne SEO, podstawowa analiza intencji, standardowe integracje i pomiar, CMS opcjonalnie zgodnie z ofertą, 2 rundy. | 5–8 h |
| Growth | 6 990 zł | Do 12 podstron, CMS, rozszerzona analiza intencji i integracje ustalone w wycenie, pomiar, 2 rundy. | 8–12 h |

Pakiety liczą uzgodnione publiczne podstrony, a oferta osobno wskazuje zakres tłumaczeń, treści, migracji URL i integracji. Termin 3–7 dni jest hipotezą dla prostych zleceń z kompletnymi materiałami i sprawnym odbiorem. W roboczym cenniku miesięcznym Hosting & Care kosztuje 99 zł netto (hosting, TLS, monitoring), Business Care 199 zł (utrzymanie, raport i limit drobnych zmian), SEO Monitor 399 zł (monitoring i rekomendacje), a Growth SEO od 799 zł (uzgodniona aktywna optymalizacja i treści). Przed sprzedażą ustalić limity, koszty dostawców i czas reakcji. Na pilotażu oddzielić rentowność abonamentu od wdrożenia.

| KPI | Definicja i proponowany próg | Kiedy i kto |
| --- | --- | --- |
| Aktywna praca i przewidywalność | Czas człowieka od zatwierdzonego briefu do odbioru testowego. Ocena per demonstracja według wspólnej reguły odbioru Business. Cel porównawczy ≤ 70% zmierzonego ręcznego czasu fazy 0 przy równym zakresie. Zapisać też czas kalendarzowy i odchylenia zakresu. | Każde demo, wykonawca. |
| Preview handlowe | ≤ 20 min aktywnej pracy na koncepcję dla zakwalifikowanego klienta, od gotowego briefu do URL. Pełna realizacja i UAT mają oddzielny pomiar. | Każdy preview handlowy, właściciel sprzedaży. |
| Koszt i interwencje | Proponowany limit 100 zł kosztu AI na pełne demo i do 3 nieplanowanych interwencji na demo. Po wyczerpaniu limitu zapisać przyczynę i decyzję, czy zatwierdzić kolejny przebieg. Koszt liczyć z fakturowania dostawcy lub jawnej estymacji przy abonamencie. | Każde demo, wykonawca. |
| Jakość i niezawodność | 3/3 dem z zaliczonymi bramkami, brak otwartych problemów blokujących, 3/3 zaakceptowane wizualnie. Jedno udokumentowane wznowienie i jeden restore zweryfikowane w stagingu. | Przed ofertą, reviewer i operator. |
| Widoczność | 100% zaplanowanych publicznych URL przechodzi kontrolę indeksowalności. Raport po 7, 30 i 90 dniach zawiera zgłoszone, wykryte i zaindeksowane URL oraz wyświetlenia i kliknięcia według Search Console. GEO raportować osobno z wielkością próby. | Przy starcie i po nim, opiekun SEO. |
| Lejek pilotażowy | Celem na 30 dni jest 20 celnych odpowiedzi na aktywne zapytania, 5 rozmów z partnerami, 5 rozmów z zakwalifikowanymi klientami, 3 oferty i co najmniej 1 płatny pilotaż. Kwalifikacja wymaga potrzeby, dopasowanego budżetu i decydenta. Obliczać rozmowy/zapytania, oferty/rozmowy i sprzedaże/oferty. | Tygodniowo per kanał, właściciel sprzedaży. |
| Konwersje klienta | Podstawowa konwersja to prawidłowe zgłoszenie do kontaktu albo wyceny. Kliknięcia tel/mail to działania wspierające. Raportować liczniki, mianownik mierzalnych sesji i wpływ zgód na pokrycie. Brak danych, zerowy mianownik i zero konwersji mają osobne statusy. | Po starcie, właściciel projektu. |
| Ekonomia projektu | `(przychód netto − koszty bezpośrednie) / wszystkie godziny człowieka`. Wliczyć zdobywanie klienta, brief, produkcję, poprawki, odbiór i serwis gwarancyjny. Próg do oceny w pilocie wynosi 220 zł/h i odpowiada poziomowi odniesienia z rozmowy. Kontrolować też koszt kanału, rzeczywistą marżę utrzymania i czas wsparcia na klienta miesięcznie. | Po odbiorze i po pierwszym miesiącu utrzymania, właściciel. |

**Decyzja po pilocie.** Po spełnieniu wspólnej reguły odbioru Business uruchomić sprzedaż w ograniczonym zakresie. Po 30 dniach utrzymać skalę oferty tylko przy dowodzie popytu i opłacalności. Jeżeli jakość przechodzi, ale nakład lub cena się rozjeżdżają, skorygować zakres, cenę lub pojedynczy etap i powtórzyć pomiar. Przy blokadzie bezpieczeństwa, przywracania danych albo publikacji wstrzymać start do jej zamknięcia.

## Instrukcja niezależnego Claude review

**Roadmapa oczekuje na review.** Przy sporządzaniu dokumentu lokalny Claude Code nie miał aktywnego logowania.

Zlecić osobnej sesji Claude Code z rolą `foundation-reviewer` oraz dostępem wyłącznie `Read`, `Glob`, `Grep`. Przekazać dokładne SHA obu gałęzi z audytu, patch dodający ten dokument (w treści lub jako plik dostępny do odczytu), kryteria z zadania i raport wykonawcy. Reviewer dostaje materiał bez sekretów, danych klientów oraz prywatnych logów. Skonfigurować brak narzędzi zapisu i brak zewnętrznych konektorów w sesji. Reviewer ma najwyżej 6 tur. Bez implementacji, uruchamiania poleceń i testów, delegowania, commitów, publikacji, zmian GitHub i dostępu do produkcji. [Definicja roli](../../.claude/agents/foundation-reviewer.md), [kontrakt 09](09-agents-skills-and-workflows.md#kontrakt-wykonawczy-reviewera).

> Oceń roadmapę jako propozycję do wykonania. Czy fakty odpowiadają wskazanym rewizjom i dokumentom 13, 16, 17? Sprawdź powtórne budowanie istniejących funkcji, kolejność i kompletność faz, możliwość zmierzenia AC, granice manifestu i Playbooka, operacje na danych, zgody, podgląd, zatwierdzanie produkcji, koszt i wiarygodność trzech demonstracji. Czy zakres pozostaje zgodny z ADR startera i zadaniem? Dla braku dowodu opisz, jaki plik lub wynik sprawdzić. Zakończ po ocenie dostarczonego zakresu.

Odpowiedź po polsku do 300 słów. Uporządkuj findings od najwyższej ważności. **P0** blokuje z powodu bezpieczeństwa, utraty danych albo niemożności realizacji, **P1** to istotna niezgodność, luka lub regresja, **P2** to mierzalna poprawka przed pilotażem, **P3** to drobna uwaga mająca wpływ na wykonanie. Każdy finding zawiera `[P#] tytuł | ścieżka:linia lub symbol | dowód | skutek | warunek odtworzenia / sprawdzenia`. Rozdziel potwierdzone findings i brakujące dowody. Przy braku findings określ sprawdzone źródła i ograniczenia.

Podaj jeden werdykt. `APPROVE` (można przedstawić do akceptacji człowieka), `REQUEST_CHANGES` (wskazane korekty blokują akceptację) albo `INSUFFICIENT_EVIDENCE` (konkretny brak uniemożliwia werdykt). Dołącz rewizję, badany zakres i kontrole, których wyników nie dostarczono. Jeśli Claude nie jest dostępny, stan pozostaje „oczekuje na review”, z podaniem powodu. Wynik review nie jest zatwierdzeniem implementacji ani releasu.
