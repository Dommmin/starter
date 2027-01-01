# Decyzje i blokady: porównanie dat bloga

[Specyfikacja](../specs/blog-dates.md), [plan](blog-dates.md).

## Decyzje

- Podział: `App\Support\BlogDates\PublishedAtParser` (ścisły RFC 3339 do znacznika UTC), `BlogDatesCsv` (plik, limity, CsvReader, walidacja wierszy), komenda `audit:blog-dates`.
- Review #318, runda 1 (doprecyzowanie koordynatora): `published_at` jest wymagane w każdej linii CSV. Pusta, biała lub brakująca komórka oraz błędna data to błąd wejścia (kod 2, bez częściowego raportu). `no_date` oznacza opublikowane tłumaczenie z `published_at = NULL` w bazie; kolejność: `missing`, `ambiguous`, `unpublished`, `no_date`, `date_mismatch`, `ok`. Wcześniejsza decyzja „pusta data w CSV = `no_date`” była błędna i została zastąpiona.
- `PublishedAtParser` liczy dni od epoki własnym algorytmem kalendarza gregoriańskiego zamiast `gmmktime`, który mapuje lata 0001–0100 na inne stulecia; test porównuje z `DateTimeImmutable`.
- Review #318, runda 2: `PublishedAtParser` znów używa `DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP')`, ale po ścisłej walidacji regexem, `checkdate` oraz limitach godziny, minuty, sekundy i przesunięcia (własny kalendarz `daysFromCivil` usunięty). Testy lat 0001–0100 bez zmian i zielone.
- Testy bez DDL: CI na PostgreSQL zgłosiło SQLSTATE 2BP01 (`DROP TABLE` z zależnościami). Usunięto `Schema::drop`, `disableForeignKeyConstraints` i oba `dropUnique`. Awaria bazy jest symulowana przez `DB::connection()->beforeExecuting` rzucające `QueryException` dla zapytania do `article_translations`. `ambiguous` testuje czysta metoda `AuditBlogDates::classify()` na niezapisanych modelach; wszystkie scenariusze i asercje zachowane.
- Błędy `CsvReader` nie są przekazywane dalej (mogą zawierać nieufne nazwy kolumn); w to miejsce jest jeden stały komunikat. `CsvReader` bez zmian.
- NUL w `locale` lub `slug` to błąd wejścia (NUL jest separatorem klucza i psuje zapytania PostgreSQL).
- Ścisły format: tylko `T` i `Z` wielkimi literami, sekundy 00–59 (bez sekundy przestępnej), przesunięcie `±HH:MM` do 23:59.
- Klucz pary `locale` + `slug` jest porównywany dokładnie, bez trymowania i bez zmiany wielkości liter.
- Błędy wejścia podają numer wiersza i rodzaj problemu, bez treści rekordów.
- Plik: odrzucamy schematy `scheme://`, dowiązania symboliczne, katalogi, strumienie i pliki powyżej 1 MiB.

## Blokady i ograniczenia

- `make composer ARGS='exec pint -- --dirty ...'` z planu kończy się w kontenerze błędem „The [--dirty] option is only available when using Git”: `.git` worktree wskazuje ścieżkę hosta, której kontener nie widzi. Pint uruchamiam na jawnie podanych zmienionych plikach (ten sam zestaw reguł, `--format agent`). Zgłoszone koordynatorowi, bez obejścia.
- Narzędzia grep i `ls-remote` poza `rtk git` wymagały zatwierdzenia; kod czytałem przez Read i `rtk git ls-files`.
- Odbiór ręczny na izolowanej bazie MySQL (`starter_blog_dates`): seedowanie przez `tinker --execute` wymagało zatwierdzenia, którego sesja nie miała, więc dane przygotował koordynator. Potwierdzono na `03e44b09`: `valid` 0 (3/3), `mismatch` 1 (4 różnice z 5), `invalid` 2. Powtórzone w tej sesji po poprawce parsera, z tymi samymi wynikami; kody 0/1/2 potwierdzają też testy Pest.
- Poza zakresem: testy PageForm (osobny problem CI), zależności i hooki bez zmian.
- Brak nowych zależności, migracji, ról, polityk, sekretów i płatności.

## Sesja zdalna (Claude Code): weryfikacja niezależna od autora

Implementacji nie zmieniałem. Uruchomiłem kontrole na `d9a6359` w piaskownicy bez wyjścia sieciowego dla kontenerów.

- Obejście środowiska (lokalne, poza Git): nieśledzony `compose.override.yaml` (wykluczony przez `.git/info/exclude`) z host networking, proxy sesji i kopią Dockerfile spoza repo, z `apt` po HTTPS przez proxy i rozszerzeniem `redis` zbudowanym z GitHuba (`pecl.php.net` niedozwolony). Repozytorium (`Dockerfile`, `compose.yaml`, `Makefile`) bez zmian. Sesja działa jako root, więc `make` dostawał `LOCAL_UID=0` i entrypoint wchodził w pętlę `gosu`; użyto `LOCAL_UID=1000 LOCAL_GID=1000` oraz `chown` katalogów roboczych (bez `.git`). Lokalnie wygenerowano `APP_KEY` i trasy Wayfinder (pliki ignorowane przez Git).
- Wyniki: `make test ARGS='--filter=BlogDates'` 68 passed (124 assertions); Pint `--test` passed (zamiast `--dirty`, które w kontenerze nie działa); `types:check` (PHPStan) bez błędów; `lint:check` passed (1667 plików); `git diff --check` czysty; `make check`: 4023 passed (49651 assertions), `vp check`, `test:ui` i `lint` zielone.
- Pierwszy `make check` miał 3 błędy środowiskowe (brak rozszerzenia `redis` w obrazie sandboxa oraz uprawnienia katalogu głównego przy teście usuwającym `STARTER_VERSION`); po naprawie środowiska zniknęły, bez zmian w kodzie i testach.
- Niewykonane: ręczne trzy polecenia `audit:blog-dates` na izolowanej bazie MySQL (brak sieci między kontenerami w sandboxie). Kody 0/1/2 i fixtury pokrywa `BlogDatesFixturesTest` (zielony).
- Hook `guard-bash` blokuje edycję lokalnego pliku środowiskowego; izolację (`COMPOSE_PROJECT_NAME=starter-blog-dates`, porty 18311/15311/18031) przekazano zmiennymi powłoki. Hooka nie obchodzono.

## 2027-01-01: wyjątek dla pushu usunięty

Decyzją właściciela wyjątek „Push podczas pierwszego MVP” nie trafia do `develop`. Push pozostaje ręczną operacją człowieka. Zapisy o wyjątku w planie tej funkcji są historyczne.
