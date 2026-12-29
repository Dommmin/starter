# Porównanie dat publikacji bloga

Plan zaakceptowany. [Zakres, kryteria i wyłączenia](../specs/blog-dates.md). Samodzielna gałąź `feature/blog-dates` od `853be265`. Bez zależności od drugiego PR. Szacunek 1–2 dni pracy i 30 minut odbioru.

## Izolacja

W osobnym worktree ustaw poniższe wartości w nowym lokalnym .env z .env.example. Nie nadpisuj istniejącego pliku. MySQL działa tylko we własnej sieci Compose. Pest używa SQLite w pamięci. Nie przenoś .env do Git ani sesji zdalnej.

```dotenv
COMPOSE_PROJECT_NAME=starter-blog-dates
APP_PORT=18311
VITE_PORT=15311
MAILPIT_PORT=18031
APP_URL=http://localhost:18311
DB_DATABASE=starter_blog_dates
```

Sprawdź `docker compose --profile mysql config --quiet` oraz dostępność portów. Przygotuj wyłącznie świeże izolowane środowisko przez `make setup`. Jeśli Docker jest niedostępny, zapisz blokadę i nie uruchamiaj PHP na hoście.

## Etapy

- [x] Przygotuj testy CSV, błędnej daty, duplikatu i różnych przesunięć. Dodaj walidację wejścia i komendę z pomocą CLI.
- [x] Porównaj ArticleTranslation z aktywnym Article. Przetestuj wszystkie wyniki, dwa języki tego samego sluga, kosz i zaplanowaną publikację.
- [x] Sprawdź w Pest powtórzenie raportu przy zamrożonym czasie, brak zmian w bazie oraz liczbę zapytań dla 100 tłumaczeń.
- [x] Dodaj syntetyczne CSV valid.csv, mismatch.csv i invalid.csv w tests/Fixtures/BlogDates/ oraz opisz pasujące dane w teście. Uruchom odbiór i podaj wyniki, SHA i ryzyka.

## Po każdym etapie

```sh
make test ARGS='--filter=BlogDates'
make composer ARGS='exec pint -- --dirty --format agent'
make composer ARGS='types:check'
make composer ARGS='lint:check'
git diff --check
```

Ukończ cały zaakceptowany plan bez pytań między etapami. Nie osłabiaj testów. Wyniki i checkboxy aktualizuj przed każdym commitem. Sprawdź status i oba diffy zgodnie z AGENTS.md. Commituj tylko własne pliki zgodnie z Conventional Commits. Decyzje i blokady zapisuj w `docs/plans/blog-dates-decisions.md`. Przy nowych zależnościach, migracjach, auth, rolach, politykach, sekretach lub płatnościach pomiń zablokowaną część i kontynuuj niezależne prace. W ramach zgody na pierwsze MVP po zielonych kontrolach każdego etapu wypchnij zwykłym pushem wyłącznie własną gałąź `feature/blog-dates` na origin zgodnie z AGENTS.md. Po wygaśnięciu wyjątku push wykonuje człowiek.

## Odbiór

- [x] Na izolowanej bazie syntetycznej przygotuj dane zgodne z testem. Wykonaj poniższe polecenia osobno. Oczekuj odpowiednio kodów 0, 1 i 2 z Artisan. GNU Make może zamienić kody błędów na 2, więc potwierdź dokładne kody w Pest. Wynik: dane przygotował koordynator na MySQL `starter_blog_dates`; `valid.csv` 0 (3/3 ok), `mismatch.csv` 1 (4 różnice z 5), `invalid.csv` 2. Powtórzone bez nowego seedowania po poprawce parsera: te same wyniki JSON; Make pokazał dla `mismatch.csv` kod 2 (zamiana 1 na 2), a wewnętrzny kod 1 widać w „Error 1”.
- [x] Porównaj wynik z każdym kryterium specyfikacji. Uruchom `make check`. Odnotuj niewykonane kontrole. Wynik: `make check` zielony, 4023 testy Pest (49651 asercji); `BlogDates` 68 testów; PHPStan, `lint:check`, Pint, `git diff --check` czyste. Niewykonane: Pint z `--dirty` (brak gita w kontenerze), uruchomiony na jawnych plikach.
- [x] Po ostatnim pushu przygotuj draft PR do develop. Codex sprawdzi poprawność, testy, OWASP i wydajność. Poprawki wracają do tej samej sesji, maksymalnie dwie rundy. Pozostałe uwagi trafią do raportu. Bez merge i deployu.

```sh
make artisan ARGS='audit:blog-dates tests/Fixtures/BlogDates/valid.csv --json'
make artisan ARGS='audit:blog-dates tests/Fixtures/BlogDates/mismatch.csv --json'
make artisan ARGS='audit:blog-dates tests/Fixtures/BlogDates/invalid.csv --json'
```
