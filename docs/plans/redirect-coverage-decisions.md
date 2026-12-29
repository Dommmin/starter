# Decyzje i blokady: kontrola przekierowań z CSV

Plan: [redirect-coverage](redirect-coverage.md). Specyfikacja: [redirect-coverage](../specs/redirect-coverage.md).

## Decyzje

- **Etap 1, wejście w jednym miejscu.** `App\Support\Redirects\RedirectCoverageInput` czyta plik przez istniejący `CsvReader` i normalizuje przez `CsvValue` oraz `RedirectPath` (bez zmian importera). Komenda tylko woła tę klasę.
- **Błędy bez wartości.** Komunikaty `CsvReader` zawierają nazwy nagłówków z pliku, więc przy błędzie struktury komenda pokazuje jeden stały komunikat. Błędy wierszy mają postać `Line N: pole ...` bez treści komórek.
- **Status.** Pusta komórka daje 301, każda inna wartość musi być 301 lub 302; literówka nie zamienia się w domyślną. `is_active` analogicznie (puste = aktywna, nieznane słowo = błąd).
- **NUL i znaki sterujące w źródle** sprawdzane po normalizacji (obejmuje `%00` zdekodowane przez `RedirectPath::source`) oraz źródło `/`, zastrzeżone i dłuższe niż 512 znaków. Cel: `RedirectPath::isValidTarget` i do 2048 znaków. Reguły łańcuchów i pętli z importera nie należą do kontroli.
- **Plik lokalny.** Odrzucane są ścieżki ze schematem (`https:`, `php:`, `file:`), katalogi, pliki nieregularne, puste i większe niż 1 MiB. Limit rekordów 1000 egzekwuje `CsvReader`.
- **Kody 2 i 3 na stderr** przez `getErrorStyle()`. Błąd bazy (dowolny `Throwable` z porównania) daje stały komunikat bez treści wyjątku i kod 3.
- **Etap 2, długości w znakach.** Reguły `max:512` i `max:2048` edytora liczą znaki (`mb_strlen`), więc kontrola robi to samo; testy granic z `ą`/`ł` (512 i 2048 znaków przyjęte, +1 odrzucone).
- **Dowiązania** (`is_link`) są odrzucane jak niezwykłe pliki.
- **Niepoprawny UTF-8 po percent decoding** (`%FF`) odrzucany przed `RedirectPath::source`, bo `mb_strtolower` zamieniłby go cicho na `?`. Sprawdzana jest tylko część ścieżki, nie query.
- **Porównanie** przez `DB::table('redirects')` (bez modeli, zdarzeń, cache i middleware), `whereIn` po 500 źródeł, wynik kluczowany dokładnym ciągiem, aby kolacja MySQL nie zrównała bliskich źródeł. Całe zapytanie to 1 zapytanie na ≤500 wierszy. Cel porównywany jako tekst z zapisanym `target`.
- **Wspólne klasy** (`CsvReader`, `RedirectPath`, `RedirectImport`) bez zmian.

## Blokady i uwagi

- `make composer ARGS='exec pint -- --dirty ...'` kończy się błędem „The [--dirty] option is only available when using Git” (kontener nie widzi `.git` worktree). Zgodnie ze zleceniem Pint działa na jawnej liście zmienionych plików, a `lint:check` obejmuje całe repo.
- `rtk grep` i `rtk sed -i` wymagały zatwierdzenia w tej sesji; nie obchodziłem tego, pliki czytałem i edytowałem narzędziami do plików.
- Ręczne sprawdzenie na MySQL wykonuje koordynator.
- **Odbiór na izolowanej bazie (do wykonania przez koordynatora).** `make artisan ARGS='tinker --execute=...'` do zasiania danych wymagało zatwierdzenia, więc nie obchodziłem blokady. Bez danych `valid.csv` daje `missing` dla 4 wierszy (komenda działa; make zamienia kod 1 na 2). Zasiej w izolowanej bazie syntetyczne dane z `RedirectCoverageFixturesTest` (`seedCoverageFixtureRedirects`) przez `make artisan ARGS='tinker'`:

  ```php
  foreach ([['/oferta','/nowa',301,true],['/uslugi','/services',302,true],['/archiwum','/blog',301,false],['/zażółć','https://new.example/path?x=1#f',301,true]] as [$s,$t,$c,$a]) {
      App\Models\Redirect::query()->create(['source_path'=>$s,'target'=>$t,'status_code'=>$c,'is_active'=>$a]);
  }
  ```

  Potem trzy polecenia z planu. Oczekiwane wyniki (kody 0/1/2; przez make 0/2/2): valid → 4×`ok`; mismatch → `ok`, `target_mismatch`, `activity_mismatch`, `status_mismatch`, `missing`; invalid → błędy wierszy 3 (duplikat źródła) i 3 (status) bez raportu. Dokładne kody potwierdza `RedirectCoverageFixturesTest`.
- Po odbiorze usuń dane testowe z izolowanej bazy (nie robił tego agent).
