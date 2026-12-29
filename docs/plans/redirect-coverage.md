# Kontrola wdrożonych przekierowań z CSV

Plan zaakceptowany. [Zakres, kryteria i wyłączenia](../specs/redirect-coverage.md). Samodzielna gałąź `feature/redirect-coverage` od `853be265`. Bez zależności od drugiego PR. Szacunek 1–2 dni pracy i 30 minut odbioru.

## Izolacja

W osobnym worktree ustaw poniższe wartości w nowym lokalnym .env z .env.example. Nie nadpisuj istniejącego pliku. MySQL działa tylko we własnej sieci Compose. Pest używa SQLite w pamięci. Nie przenoś .env do Git ani sesji zdalnej.

```dotenv
COMPOSE_PROJECT_NAME=starter-redirect-coverage
APP_PORT=18312
VITE_PORT=15312
MAILPIT_PORT=18032
APP_URL=http://localhost:18312
DB_DATABASE=starter_redirect_coverage
```

Sprawdź `docker compose --profile mysql config --quiet` oraz dostępność portów. Przygotuj wyłącznie świeże izolowane środowisko przez `make setup`. Jeśli Docker jest niedostępny, zapisz blokadę i nie uruchamiaj PHP na hoście.

## Etapy

- [x] Przygotuj testy nagłówków, normalizacji źródeł, zduplikowanych adresów i niedozwolonych kodów. Dodaj walidację wejścia i pomoc CLI. (Etap 1: `RedirectCoverageInput`, komenda z kodem 2 dla błędnego wejścia; porównanie dodał etap 2.)
- [x] Dodaj porównanie z Redirect bez wywoływania middleware. Pokryj wszystkie wyniki, domyślne pola, query, fragment i zewnętrzny cel. (Etap 2: `CompareRedirectCoverage`, `RedirectCoverageResult`, kody 0/1/2/3; dodatkowo mb_strlen, odrzucenie dowiązań i niepoprawnego UTF-8 po percent decoding.)
- [x] Sprawdź w Pest brak HTTP, brak zmian liczników, powtarzalność JSON i liczbę zapytań dla 100 reguł. (Etap 3: `RedirectCoverageCommandTest`, 100 reguł = 1 zapytanie do `redirects`.)
- [x] Dodaj syntetyczne CSV valid.csv, mismatch.csv i invalid.csv w tests/Fixtures/RedirectCoverage/ oraz opisz pasujące dane w teście. Uruchom odbiór i podaj wyniki, SHA i ryzyka. (Fixtures i `RedirectCoverageFixturesTest` gotowe; odbiór na MySQL w sekcji Odbiór i w decyzjach.)

## Po każdym etapie

```sh
make test ARGS='--filter=RedirectCoverage'
make composer ARGS='exec pint -- --dirty --format agent'
make composer ARGS='types:check'
make composer ARGS='lint:check'
git diff --check
```

Ukończ cały zaakceptowany plan bez pytań między etapami. Nie osłabiaj testów. Wyniki i checkboxy aktualizuj przed każdym commitem. Sprawdź status i oba diffy zgodnie z AGENTS.md. Commituj tylko własne pliki zgodnie z Conventional Commits. Decyzje i blokady zapisuj w `docs/plans/redirect-coverage-decisions.md`. Przy nowych zależnościach, migracjach, auth, rolach, politykach, sekretach lub płatnościach pomiń zablokowaną część i kontynuuj niezależne prace. W ramach zgody na pierwsze MVP po zielonych kontrolach każdego etapu wypchnij zwykłym pushem wyłącznie własną gałąź `feature/redirect-coverage` na origin zgodnie z AGENTS.md. Po wygaśnięciu wyjątku push wykonuje człowiek.

## Odbiór

- [x] Na izolowanej bazie syntetycznej przygotuj dane zgodne z testem. Wykonaj poniższe polecenia osobno. Oczekuj odpowiednio kodów 0, 1 i 2 z Artisan. GNU Make może zamienić kody błędów na 2, więc potwierdź dokładne kody w Pest. (Koordynator na `570498ec` w `starter_redirect_coverage`: valid = 0, 4/4 `ok`; mismatch = 1, 4 różnice na 5; invalid = 2, komunikat o `status_code`, bez raportu. Powtórzone w review, runda 1, na tych samych danych: ten sam wynik; przez make kody 0/2/2. Dokładne kody potwierdza `RedirectCoverageFixturesTest`. Dane zostają w bazie.)
- [x] Porównaj wynik z każdym kryterium specyfikacji. Uruchom `make check`. Odnotuj niewykonane kontrole. (Kryteria pokrywają testy `RedirectCoverage*`; `make check` zielony po rundzie 1.)
- [x] Po ostatnim pushu przygotuj draft PR do develop. Codex sprawdzi poprawność, testy, OWASP i wydajność. Poprawki wracają do tej samej sesji, maksymalnie dwie rundy. Pozostałe uwagi trafią do raportu. Bez merge i deployu. (Draft PR #319; runda 1: węższy wyjątek bazy kodu 3; runda 2: wygenerowany typ `RedirectCoverageResult` w `generated.d.ts`.)

```sh
make artisan ARGS='audit:redirect-coverage tests/Fixtures/RedirectCoverage/valid.csv --json'
make artisan ARGS='audit:redirect-coverage tests/Fixtures/RedirectCoverage/mismatch.csv --json'
make artisan ARGS='audit:redirect-coverage tests/Fixtures/RedirectCoverage/invalid.csv --json'
```
