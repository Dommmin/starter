# Kontrola wdrożonych przekierowań z CSV

Przed przekazaniem strony właściciel porównuje wykaz starych adresów z aktywnymi regułami Laravel. Kontrola obejmuje także adresy nieobecne w sitemapie. Nie wykonuje żądań HTTP.

## Kryteria akceptacji

- [ ] Wejście to CSV importu przekierowań z wymaganymi `source,target` i opcjonalnymi `status_code,is_active`. Użyj reguł normalizacji RedirectImport i RedirectPath, domyślnie 301 i aktywne. Przyjmij tylko 301/302. Odrzuć błędne wartości przed zastosowaniem domyślnych oraz źródła zastrzeżone i root.
- [ ] `https://old.example/Oferta/?a=1,/nowa,301` odpowiada źródłu `/oferta`. Drugi taki klucz po normalizacji unieważnia plik. Zachowaj query i fragment celu zgodnie z RedirectPath. Zewnętrzny cel porównaj jako tekst bez odwiedzania.
- [ ] Czytaj zapisane Redirect według source_path. Pierwsza różnica rozstrzyga w kolejności `missing`, `activity_mismatch`, `status_mismatch`, `target_mismatch`, w przeciwnym razie `ok`. Jawnie nieaktywna reguła w CSV wymaga takiej samej w bazie.
- [ ] Zmiana celu, kodu lub aktywności tylko w CSV daje odpowiedni wynik. Liczniki hits i last_hit_at pozostają bez zmian.

## Poza zakresem

Zapis reguł, zmiany importera i middleware, historia slugów, analiza łańcuchów, dostępność stron docelowych i audyt SEO.

## Kontrakt CLI

```sh
make artisan ARGS='audit:redirect-coverage tests/Fixtures/RedirectCoverage/valid.csv --json'
```

- [ ] Użyj istniejącego CsvReader. Tylko lokalny zwykły plik CSV do 1 MiB i 1–1000 rekordów. Odrzuć strumienie, brak wymaganych wartości i powtórzone klucze. Nie pobieraj URL.
- [ ] Kod 0 oznacza pełną zgodność, 1 co najmniej jedną różnicę, 2 błąd wejścia bez częściowego raportu. Błąd bazy kończy kontrolę kodem 3. Bez treści rekordów i szczegółów połączenia w błędach.
- [ ] Tryb tekstowy i JSON pokazują liczbę sprawdzonych i niezgodnych wierszy oraz numer i wynik każdego wiersza w kolejności CSV. JSON dla jednego zgodnego rekordu ma postać `{"checked":1,"different":0,"rows":[{"line":2,"result":"ok"}]}`. Błędy 2 i 3 trafiają do stderr.
- [ ] Wyłącznie odczyt. Rekordy spoza CSV nie wpływają na wynik. Bez zapytań per wiersz, maksymalnie 5 zapytań do tabel domenowych na 100 wierszy.

[Plan i odbiór](../plans/redirect-coverage.md)
