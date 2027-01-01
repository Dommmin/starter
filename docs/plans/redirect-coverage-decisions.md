# Decyzje i blokady: kontrola przekierowań z CSV

Plan: [redirect-coverage](redirect-coverage.md). Specyfikacja: [redirect-coverage](../specs/redirect-coverage.md).

## Decyzje

- **Etap 1, wejście w jednym miejscu.** `App\Support\Redirects\RedirectCoverageInput` czyta plik przez istniejący `CsvReader` i normalizuje przez `CsvValue` oraz `RedirectPath` (bez zmian importera). Komenda tylko woła tę klasę.
- **Błędy bez wartości.** Komunikaty `CsvReader` zawierają nazwy nagłówków z pliku, więc przy błędzie struktury komenda pokazuje jeden stały komunikat. Błędy wierszy mają postać `Line N: pole ...` bez treści komórek.
- **Status.** Pusta komórka daje 301, każda inna wartość musi być 301 lub 302; literówka nie zamienia się w domyślną. `is_active` analogicznie (puste = aktywna, nieznane słowo = błąd).
- **NUL i znaki sterujące w źródle** sprawdzane po normalizacji (obejmuje `%00` zdekodowane przez `RedirectPath::source`) oraz źródło `/`, zastrzeżone i dłuższe niż 512 znaków. Cel: `RedirectPath::isValidTarget` i do 2048 znaków. Reguły łańcuchów i pętli z importera nie należą do kontroli.
- **Plik lokalny.** Odrzucane są ścieżki ze schematem (`https:`, `php:`, `file:`), katalogi, pliki nieregularne, puste i większe niż 1 MiB. Limit rekordów 1000 egzekwuje `CsvReader`.
- **Kody 2 i 3 na stderr** przez `getErrorStyle()`. Kod 3 dają tylko wyjątki bazy (`PDOException`, w tym `QueryException`) z porównania, ze stałym komunikatem bez treści wyjątku. Błąd programu nie jest klasyfikowany jako błąd bazy i przechodzi dalej (review PR #319, runda 1).
- **Etap 2, długości w znakach.** Reguły `max:512` i `max:2048` edytora liczą znaki (`mb_strlen`), więc kontrola robi to samo; testy granic z `ą`/`ł` (512 i 2048 znaków przyjęte, +1 odrzucone).
- **Dowiązania** (`is_link`) są odrzucane jak niezwykłe pliki.
- **Niepoprawny UTF-8 po percent decoding** (`%FF`) odrzucany przed `RedirectPath::source`, bo `mb_strtolower` zamieniłby go cicho na `?`. Sprawdzana jest tylko część ścieżki, nie query.
- **Porównanie** przez `DB::table('redirects')` (bez modeli, zdarzeń, cache i middleware), `whereIn` po 500 źródeł, wynik kluczowany dokładnym ciągiem, aby kolacja MySQL nie zrównała bliskich źródeł. Całe zapytanie to 1 zapytanie na ≤500 wierszy. Cel porównywany jako tekst z zapisanym `target`.
- **Wspólne klasy** (`CsvReader`, `RedirectPath`, `RedirectImport`) bez zmian.
- **Typ enuma (review PR #319, runda 2).** CI `quality` na `570498ec` wykryło brak wygenerowanego typu `RedirectCoverageResult`. `make composer ARGS='types:generate'` uruchomione dwa razy dało ten sam wynik: w `resources/js/types/generated.d.ts` dochodzi wyłącznie nowy typ enuma (+6 linii); plik niedotykany ręcznie.

## Blokady i uwagi

- `make composer ARGS='exec pint -- --dirty ...'` kończy się błędem „The [--dirty] option is only available when using Git” (kontener nie widzi `.git` worktree). Zgodnie ze zleceniem Pint działa na jawnej liście zmienionych plików, a `lint:check` obejmuje całe repo.
- `rtk grep` i `rtk sed -i` wymagały zatwierdzenia w tej sesji; nie obchodziłem tego, pliki czytałem i edytowałem narzędziami do plików.
- Zasianie danych przez `make artisan ARGS='tinker --execute=...'` wymagało zatwierdzenia i agent go nie obchodził; odbiór wykonał koordynator.

## Odbiór na MySQL

Wykonał koordynator w bazie `starter_redirect_coverage` na commicie `570498ec` (dane syntetyczne zgodne z `RedirectCoverageFixturesTest`):

- `valid.csv`: kod 0, 4 z 4 `ok`.
- `mismatch.csv`: kod 1, 4 różnice na 5 wierszy.
- `invalid.csv`: kod 2, komunikat o `status_code`, bez raportu.

Dane odbioru pozostają w bazie; nic nie jest usuwane.

## 2027-01-01: wyjątek dla pushu usunięty

Decyzją właściciela wyjątek „Push podczas pierwszego MVP” nie trafia do `develop`. Push pozostaje ręczną operacją człowieka. Zapisy o wyjątku w planie tej funkcji są historyczne.
