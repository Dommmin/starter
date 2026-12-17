# Dema branżowe poza starterem: plan podziału

> **Dla wykonawcy:** po akceptacji planu użyj superpowers:subagent-driven-development albo superpowers:executing-plans. Każdy PR realizuj osobno, w kolejności z sekcji „Kolejność”.

Stan na 2026-12-16, `develop` @ fde31035. Status: **do akceptacji właściciela**. Ustalenia pochodzą z odczytu kodu. Niczego nie uruchamiano ani nie zmieniano.

**Cel:** 5–10 dem pod adresami `{zestaw}.demo.{domena}`, bez kodu dem w starterze i w projektach klientów.

**Architektura:** Starter dostaje trzy punkty, w których wykrywa zestaw po samych plikach. Dema mieszkają w osobnym repozytorium `starter-demos` jako pliki dokładane do startera przy budowaniu. Z jednego archiwum wdrażamy wszystkie adresy. Różni je tylko `.env`, baza i katalog `storage`.

**Dokumenty nadrzędne:** [22 — dema branżowe](../../foundation/22-industry-demos.md), [10 — publiczne demo](../../foundation/10-local-environment-deployment-and-logs.md#publiczne-demo-fala-71).

## Decyzje do podjęcia

| # | Pytanie | Rekomendacja | Dlaczego |
| --- | --- | --- | --- |
| S1 | Osobne repozytorium `starter-demos`? | **Tak, prywatne** | Starter jest publiczny, więc budowanie pobierze go bez tokenu. Teksty i zdjęcia dem nie muszą być publiczne. |
| S2 | Gdzie trzymać zdjęcia? | **W Git, w `starter-demos`** | Zmienia decyzję „poza Git” z dokumentu 22. Tamten powód (historia obciąża każdy projekt klienta) znika w osobnym repozytorium. FORMA waży 7,1 MB, więc 10 dem to ok. 70 MB. Zdjęcia mają wtedy kopię i trafiają na serwer razem z wydaniem. |
| S3 | Serwer dem | **Osobna, mała maszyna** | Każdy gość wchodzi tam do panelu jako administrator. Dokument 10 już wymaga osobnego hosta. Rozmiar ustalić po pomiarze na FORMIE. |
| S4 | Domena | Do podania | Potrzebny jeden wpis DNS `*.demo.{domena}`. |
| S5 | Certyfikaty | **Osobny na adres, odnawiany jak dziś** | Wildcard wymaga tokenu API dostawcy DNS na serwerze. Osobne certyfikaty działają z obecną metodą w `provision.sh`. To zmiana względem mojej wcześniejszej sugestii. |

S1 i S2 blokują PR 3. S3–S5 blokują dopiero PR 5. PR 1 i 2 można zacząć od razu po akceptacji planu.

## Ustalenia

| Obszar | Stan w kodzie | Skutek dla planu |
| --- | --- | --- |
| Motywy i CSS | `ThemeRegistry` wczytuje `app/Themes/*Theme.php`, a `vite.config.ts` `resources/css/themes/*.css` | Motyw dema już dziś wystarczy dołożyć jako plik |
| Wpisy we wspólnych plikach | `config/demo.php`, `lang/{pl,en,de}/admin.php`, `tests/e2e/demo-journeys.ts`, jeden test w `ThemeAssetsTest.php` | To jedyne miejsca do otwarcia (PR 2) |
| Testy zestawów | `DemoSetsTest` bierze listę z `config/demo.php`, testy motywów z rejestru | Po dołożeniu plików obejmą demo same |
| Indeksowanie | `isNoindex()` nie uwzględnia trybu demo, a seedery nie włączają `noindex` | Fikcyjne firmy mogłyby trafić do Google (PR 1) |
| Reset | `demo:reset` działa `hourly()`, czyli o pełnej godzinie | 10 instalacji przebudowałoby bazy naraz (PR 1) |
| Redis | `cache:clear` wywołuje `flushdb()`, które ignoruje prefiks | Na wspólnej bazie Redisa reset jednego dema czyściłby cache pozostałych |
| SSR | Adres `127.0.0.1:13714` jest stały w `config/inertia.php` | Osobny proces na demo wymagałby zmian. Jedno archiwum pozwala użyć jednego wspólnego procesu. |
| Budowanie | `deploy.yml` pakuje `git archive` i buduje autoloader z `--classmap-authoritative` | Pliki dem trzeba dołożyć przed `composer install` i pakować drzewo po dołożeniu |
| Serwer | `provision.sh` i pliki w `deploy/` obsługują jedną instalację (`/var/www/starter`) | Wiele instalacji wymaga własnych szablonów (PR 5) |

## Układ docelowy

```text
starter (publiczny)                    starter-demos (prywatny)
  aplikacja, design system               STARTER_REF            SHA startera
  DemoSetSeeder, RichText                demos/forma/           ścieżki jak w starterze
  zestaw neutral: wzorzec i test           app/Themes/FormaTheme.php
                                           database/seeders/Demo/Forma/…
                                           database/demo-images/forma/…
                                           lang/{pl,en,de}/themes/forma.php
                                           resources/css/themes/forma.css
                                           resources/fonts/forma/…
                                           tests/e2e/demo-sets/forma.json
                                         docs/forma-brief.md
                                         scripts/assemble.sh
                                         server/                szablony wielu instalacji
                                         .github/workflows/     ci.yml, deploy.yml
```

**Zasady:**

- Pliki dema tylko **dokładają**. `assemble.sh` przerywa pracę, gdy plik o tej ścieżce już istnieje w starterze lub innym demie.
- Nowy układ strony, prymityw lub pole danych trafia do startera zwykłym PR-em, nigdy do `starter-demos`.
- `STARTER_REF` wskazuje konkretny commit. Dema nie zmieniają się same po scaleniu czegoś w starterze.
- Projekt klienta powstaje z samego startera. Gdy klient wybierze wygląd dema, kopiujemy do jego repozytorium motyw, CSS i fonty z `demos/{zestaw}/`.

## Ograniczenia wspólne

- Bez nowych zależności, migracji i zmian ról. Pakiet Composera dopiero, gdy kopiowanie plików przestanie wystarczać.
- `APP_DEMO` nigdy na stronie klienta; wyłącznie dane syntetyczne.
- Agent nie wdraża. Utworzenie repozytorium, serwer, DNS i pierwsze wdrożenie wykonuje właściciel.
- Każdy PR: `make check`; PR 2 i 4 także `make e2e`.

## PR 1 (starter): bezpieczne publiczne demo — S

**Pliki:** `app/Repositories/Settings/SiteSettingsRepository.php`, `config/demo.php`, `routes/console.php`, `deploy/env/optional.keys`, `tests/Feature/DemoModeTest.php`, dokument 10.

- [ ] Test: przy `demo.enabled=true` i wyłączonym przełączniku strona główna ma nagłówek `X-Robots-Tag: noindex, nofollow`, a `isNoindexSwitchOn()` nadal zwraca `false`. Przy `demo.enabled=false` nagłówka nie ma.
- [ ] `isNoindex()` zwraca `true` także dla `config('demo.enabled')`. Z tej metody korzystają meta, `robots.txt`, kanał RSS i `llms.txt`.
- [ ] Test: przy `demo.reset_minute=17` zadanie `demo:reset` ma wyrażenie cron `17 * * * *`; bez ustawienia `0 * * * *`; wartość spoza 0–59 jest sprowadzana do zakresu.
- [ ] `config/demo.php`: `'reset_minute' => max(0, min(59, (int) env('DEMO_RESET_MINUTE', 0)))`; harmonogram używa `hourlyAt()`.
- [ ] `optional.keys`: `DEMO_SEEDER`, `DEMO_RESET_MINUTE`, `DEMO_IMAGES_PATH`.

Commit: `feat(demo): keep public demos out of search and spread their resets`

## PR 2 (starter): zestaw wykrywany po plikach — M

FORMA zostaje w starterze, ale przechodzi na nowe punkty. To dowód, że działają, zanim cokolwiek wyniesiemy.

**Nowe pliki:** `database/seeders/Demo/Forma/set.php`, `lang/{pl,en,de}/themes/forma.php`, `tests/e2e/demo-sets/{neutral,forma}.json`.
**Zmieniane:** `config/demo.php`, `lang/{pl,en,de}/admin.php`, `tests/e2e/demo-journeys.ts`, `tests/Feature/DemoSetTest.php`, `tests/Feature/Themes/ThemeAssetsTest.php`.

| Punkt | Kontrakt |
| --- | --- |
| Zestaw | `set.php` zwraca `['forma' => FormaDemoSeeder::class]`. `config/demo.php` łączy `neutral` z plikami `database/seeders/Demo/*/set.php`. Powtórzony klucz rzuca `LogicException`. |
| Nazwa motywu | `lang/{locale}/themes/{slug}.php` zwraca `['name' => …, 'description' => …]`. `admin.php` dołącza je pod `themes.{slug}`, więc panel i `t()` się nie zmieniają. |
| Ścieżka E2E | JSON z tablicą `DemoJourney`. `journeysOf()` czyta plik wybranego zestawu i dalej zgłasza błąd, gdy go brakuje. |

- [ ] Testy: `config('demo.seeders')` zawiera `neutral` i `forma`; powtórzony klucz przerywa wczytanie; `admin.themes.forma.name` istnieje w trzech językach; każdy motyw z rejestru ma nazwę w każdym języku.
- [ ] Wartość `DEMO_SEEDER` nadal jest tylko kluczem listy, nigdy ścieżką ani klasą (istniejący `DemoSetTest` bez zmian).
- [ ] Usunąć z `ThemeAssetsTest` przypadek wymieniający FORMĘ z nazwy. Kompozycję każdego motywu sprawdza pierwszy test w tym pliku.
- [ ] `php artisan config:cache` zachowuje listę zestawów.
- [ ] `make e2e` oraz `make e2e SET=forma` zielone.

Commit: `refactor(demo): discover demo sets, theme names and journeys from files`

## PR 3 (`starter-demos`): repozytorium z FORMĄ — M

Wymaga S1, S2 i utworzonego przez właściciela pustego repozytorium.

- [ ] `STARTER_REF` = commit `develop` **z FORMĄ już usuniętą** (głowa gałęzi PR 4 do czasu jej scalenia).
- [ ] Przenieść pliki FORMY, brief z dokumentu 23, `licences.csv` i 18 zdjęć z worktree `forma`. Sumy kontrolne zdjęć zgodne z `licences.csv`.
- [ ] `scripts/assemble.sh <katalog-startera> [zestaw…]`: kopiuje wskazane dema (domyślnie wszystkie); odmawia nadpisania pliku i wypisuje jego ścieżkę; kod wyjścia 1 bez częściowej kopii.
- [ ] Test skryptu: poprawne dołożenie, kolizja ze starterem, kolizja dwóch dem, nieznany zestaw.
- [ ] `ci.yml` na PR: pobranie startera z `STARTER_REF`, dołożenie wszystkich dem, potem `composer ci:check`, `build:ssr`, `check:budget`.
- [ ] `ci.yml` na PR: `make e2e SET={zestaw}` tylko dla zmienionych dem.
- [ ] Raz w tygodniu ten sam przebieg na aktualnym `develop`. Niepowodzenie oznacza, że zmiana w starterze zepsuła demo; nie blokuje pracy w starterze.
- [ ] README: lokalny podgląd (osobny worktree startera, `assemble.sh`, własny `COMPOSE_PROJECT_NAME` i port) oraz „nowe demo krok po kroku”.

## PR 4 (starter): usunięcie FORMY — S

Scalić dopiero, gdy CI w `starter-demos` jest zielone z FORMĄ.

- [ ] Usunąć `FormaTheme.php`, `forma.css`, fonty, `Demo/Forma/`, `demo-images/forma/`, pliki językowe i JSON ścieżki.
- [ ] Zostają: kompozycja Editorial, `DemoSetSeeder`, `RichText`, zestaw `neutral`. Po usunięciu FORMY żaden motyw w starterze nie używa Editorial, więc jej wygląd sprawdza głównie CI dem.
- [ ] Strona z zapisanym motywem `forma` wraca do domyślnego (`ThemeRegistry::find()` zwraca `null`); potwierdzić testem.
- [ ] Zaktualizować dokumenty 10, 16, 22 i 23: nowe miejsce dem, decyzja o zdjęciach, kopiowanie motywu do projektu klienta.
- [ ] `make check` i `make e2e` zielone.

Commit: `refactor(demo): move the forma set to the demos repository`

Historia Gita nadal zawiera FORMĘ. Nie przepisujemy jej: istniejące klony klientów straciłyby wspólną historię.

## PR 5 (`starter-demos`): serwer z wieloma instalacjami — M/L

Wymaga S3–S5.

| Element | Na serwer | Na demo |
| --- | --- | --- |
| Nginx, MySQL, Node | 1 | plik vhosta z certyfikatem |
| SSR | 1 wspólny proces na porcie 13714 | – |
| PHP-FPM | 1 usługa | pula `ondemand`, limit 3 procesów na start |
| Baza | – | własna baza i użytkownik z prawami tylko do niej |
| Pliki | – | `/var/www/demos/{zestaw}/` z własnym `.env` i `storage` |
| Harmonogram | szablon `demo-scheduler@.timer` | jedna instancja |
| Horizon i Redis | **nieużywane** | – |
| Backup | **brak** | treść odtwarza `demo:reset` |

Zapisy w demie są zablokowane, więc kolejka i Redis nie są potrzebne. Bez nich znika też problem wspólnego `flushdb()`. `.env` każdego dema:

```dotenv
APP_ENV=production
APP_DEMO=true
ADMIN_REQUIRE_TWO_FACTOR=false
DEMO_SEEDER=forma
DEMO_RESET_MINUTE=7
CACHE_STORE=file
SESSION_DRIVER=file
QUEUE_CONNECTION=sync
HEALTH_CHECK_REDIS=false
MAIL_MAILER=log
```

Do tego własne `APP_KEY`, `APP_URL`, `APP_NAME`, dane bazy i języki zestawu. `SESSION_DOMAIN` zostaje puste, żeby ciasteczka nie przechodziły między demami.

- [ ] `server/add-demo.sh <zestaw> <minuta>`: tworzy bazę, użytkownika, `.env`, pulę, vhost, certyfikat i timer. Ponowne uruchomienie zachowuje sekrety i niczego nie kasuje. Nazwa zestawu tylko `[a-z0-9-]+`.
- [ ] Minuty resetu co 6, żeby 10 dem rozłożyło się na całą godzinę.
- [ ] Sprawdzić `shellcheck` i przebieg na jednorazowej maszynie Ubuntu 24.04, nie na serwerze klientów.

## PR 6 (`starter-demos`): wdrożenie wszystkich dem — M

- [ ] `deploy.yml` uruchamiany ręcznie. Najpierw sprawdzenia, dopiero potem archiwum: starter z `STARTER_REF` → `assemble.sh` → `composer install` i `npm ci` → `build:ssr` → `composer ci:check` → `composer install --no-dev --classmap-authoritative` → pakowanie całego drzewa z manifestem (SHA startera, SHA dem, SHA-256).
- [ ] To samo archiwum trafia kolejno na każde demo. Błąd jednego zatrzymuje kolejne.
- [ ] Własny przepis dołącza `deploy.php` startera i nadpisuje `deploy:restart_workers`, pomijając Horizon. Wspólny SSR restartuje się raz, po ostatnim demie.
- [ ] Migracje: `demo:reset` po przełączeniu wydania zamiast `migrate`.
- [ ] Test końcowy każdego adresu: `/health/ready` 200, strona główna z treścią SSR, nagłówek `noindex`, wejście jednym kliknięciem, komunikat o demie po wysłaniu formularza.

W trakcie wdrożenia część adresów przez kilka minut ma inne wydanie niż wspólny SSR. W najgorszym razie strona wyrenderuje się w przeglądarce.

## Kolejność

```text
PR 1 ─┐
PR 2 ─┴→ PR 3 → PR 4 → PR 5 → PR 6 → pomiar na FORMIE → demo nr 2
```

PR 3 i 4 powstają razem, bo CI dem potrzebuje startera bez FORMY. Najpierw scalamy PR 4, potem ustawiamy `STARTER_REF` na jego commit w `develop` i scalamy PR 3.

Na serwerze najpierw **sama FORMA**. Po niej zmierzyć pamięć, czas `demo:reset` i dysk, i na tej podstawie dobrać maszynę dla 10 dem. Każde kolejne demo dopiero, gdy poprzednie ktoś spoza zespołu obejrzał.

## Na co uważać przy review

1. Dwa dema z tym samym UUID zdjęcia lub kluczem: budowanie ma się zatrzymać, nie nadpisać po cichu.
2. Wydanie bez jednego zdjęcia: zamiast planszy zastępczej budowanie ma zgłosić brak pliku z `licences.csv`.
3. Nieudany `demo:reset`: adres zostaje bez treści do następnej godziny. Potrzebny alert albo ponowienie (przypuszczenie z dokumentu 22, niesprawdzone).
4. Link do dema na zewnątrz: `robots.txt` blokuje odczyt, więc Google może pokazać sam adres bez treści. Pełne ukrycie wymagałoby hasła.
5. Usunięcie dema z repozytorium: instalacja na serwerze zostaje i trzeba ją zdjąć ręcznie.

## Odrzucone warianty

| Wariant | Powód |
| --- | --- |
| Gałąź lub fork na demo | Każda zmiana startera wymagałaby scalania do 10 gałęzi. |
| Pakiet Composera | Motyw, CSS, fonty i pliki językowe musiałyby wczytywać się z `vendor/`, co oznacza przebudowę rejestru i Vite. |
| Jedna instalacja przełączana po adresie | Wielodostępność w aplikacji, wykluczona w dokumentach 21 i 22. |
| Dema zostają w starterze | Przy 10 zestawach każdy klient dostaje 10 motywów i fontów, a CI startera rośnie z każdym demem. |

## Niesprawdzone

- Praca aplikacji w trybie demo bez Redisa i Horizona. Przełączniki istnieją, ale takiej konfiguracji nie uruchomiono.
- Wspólny proces SSR dla kilku instalacji.
- Zużycie pamięci i czas `demo:reset` z prawdziwymi zdjęciami na docelowej maszynie.
- Czy `LocalizationCatalogGateTest` przyjmie nazwy motywów z osobnych plików bez zmian.
- Plan PR 5 i 6 jest ogólniejszy niż 1–4. Szczegóły doprecyzować po wyborze serwera.
