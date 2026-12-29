# Porównanie dat publikacji bloga

Przed odbiorem bloga redaktor porównuje daty z eksportu z tłumaczeniami artykułów w Laravel. Wynik pozwala wykryć zmianę chwili publikacji przy przenoszeniu treści między strefami czasowymi.

## Kryteria akceptacji

- [ ] CSV ma nagłówki `locale,slug,published_at`. Kluczem jest dokładna para języka i sluga. Nie stosuj języka zastępczego. Pomiń artykuły w koszu.
- [ ] Data wymaga formatu RFC 3339 z sekundami i Z lub przesunięciem ±HH:MM, bez ułamków. Odrzuć nieistniejące daty i brak strefy. Porównuj chwilę w UTC z dokładnością do sekundy.
- [ ] Dla opublikowanego tłumaczenia `pl,wiosna,2026-07-01T10:00:00+02:00` zgadza się z 08:00 UTC. Zmiana eksportu na 09:00 UTC daje `date_mismatch`. Przyszła publikacja ze zgodną datą jest poprawna.
- [ ] Zwracaj jeden wynik na wiersz według kolejności pierwszego pasującego warunku. Brak tłumaczenia daje `missing`, kilka dopasowań `ambiguous`, status inny niż Published `unpublished`, pusta data `no_date`, inna chwila `date_mismatch`, zgodność `ok`.

## Poza zakresem

Import, poprawianie dat, sprawdzanie treści, aliasów i przekierowań, ocena widoczności na stronie, zmiany harmonogramu.

## Kontrakt CLI

```sh
make artisan ARGS='audit:blog-dates tests/Fixtures/BlogDates/valid.csv --json'
```

- [ ] Użyj istniejącego CsvReader. Tylko lokalny zwykły plik CSV do 1 MiB i 1–1000 rekordów. Odrzuć strumienie, brak wymaganych wartości i powtórzone klucze. Nie pobieraj URL.
- [ ] Kod 0 oznacza pełną zgodność, 1 co najmniej jedną różnicę, 2 błąd wejścia bez częściowego raportu. Błąd bazy kończy kontrolę kodem 3. Bez treści rekordów i szczegółów połączenia w błędach.
- [ ] Tryb tekstowy i JSON pokazują liczbę sprawdzonych i niezgodnych wierszy oraz numer i wynik każdego wiersza w kolejności CSV. JSON dla jednego zgodnego rekordu ma postać `{"checked":1,"different":0,"rows":[{"line":2,"result":"ok"}]}`. Błędy 2 i 3 trafiają do stderr.
- [ ] Wyłącznie odczyt. Rekordy spoza CSV nie wpływają na wynik. Bez zapytań per wiersz, maksymalnie 5 zapytań do tabel domenowych na 100 wierszy.

[Plan i odbiór](../plans/blog-dates.md)
