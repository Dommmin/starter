# Decyzje i blokady: porównanie dat bloga

[Specyfikacja](../specs/blog-dates.md), [plan](blog-dates.md).

## Decyzje

- Podział: `App\Support\BlogDates\PublishedAtParser` (ścisły RFC 3339 do znacznika UTC), `BlogDatesCsv` (plik, limity, CsvReader, walidacja wierszy), komenda `audit:blog-dates`.
- Pusta data w CSV jest dozwolona na wejściu i daje wynik `no_date`. Niepusta, ale błędna data jest błędem wejścia (kod 2).
- Ścisły format: tylko `T` i `Z` wielkimi literami, sekundy 00–59 (bez sekundy przestępnej), przesunięcie `±HH:MM` do 23:59.
- Klucz pary `locale` + `slug` jest porównywany dokładnie, bez trymowania i bez zmiany wielkości liter.
- Błędy wejścia podają numer wiersza i rodzaj problemu, bez treści rekordów.
- Plik: odrzucamy schematy `scheme://`, dowiązania symboliczne, katalogi, strumienie i pliki powyżej 1 MiB.

## Blokady i ograniczenia

- `make composer ARGS='exec pint -- --dirty ...'` z planu kończy się w kontenerze błędem „The [--dirty] option is only available when using Git”: `.git` worktree wskazuje ścieżkę hosta, której kontener nie widzi. Pint uruchamiam na jawnie podanych zmienionych plikach (ten sam zestaw reguł, `--format agent`). Zgłoszone koordynatorowi, bez obejścia.
- Narzędzia grep i `ls-remote` poza `rtk git` wymagały zatwierdzenia; kod czytałem przez Read i `rtk git ls-files`.
- Odbiór ręczny na izolowanej bazie MySQL (`starter_blog_dates`): seedowanie danych syntetycznych przez `tinker --execute` wymaga zatwierdzenia komendy, którego sesja nie ma. Dane opisuje `tests/Feature/Console/BlogDatesFixturesTest.php`; kody 0/1/2 potwierdzają testy Pest. Komenda dla koordynatora jest w raporcie PR.
- Brak nowych zależności, migracji, ról, polityk, sekretów i płatności.
