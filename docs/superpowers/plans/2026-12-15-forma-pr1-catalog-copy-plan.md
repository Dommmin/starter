# FORMA PR 1 — teksty list usług i realizacji w języku strony

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [22 — dema branżowe](../../foundation/22-industry-demos.md), wiersz PR 1. Kod nie był uruchamiany.

## Problem

Polska i niemiecka lista usług oraz realizacji ma angielski nagłówek `h1` i tytuł strony: `'title' => 'Services'` i `'title' => 'Projects'` w `lang/pl/public.php` (sekcje `services` i `projects`) oraz w `lang/de/public.php`. Opis pod nagłówkiem to tekst z generatora („Przeglądaj opublikowane wpisy.”). Widzi to każda strona klienta, nie tylko demo.

## Wynik końcowy

`/pl/services`, `/pl/projects`, `/de/services` i `/de/projects` mają nagłówek i opis w swoim języku, a angielskie opisy przestają być tekstem technicznym.

## Czego NIE robić

- Nie zmieniaj kluczy, tylko dziesięć wartości `title` i `description` z tabeli poniżej (cztery tytuły i sześć opisów).
- Nie zmieniaj adresów `/services` i `/projects`, etykiet menu ani generatora (`ResourceRenderer`, `stubs/`).
- Nie zmieniaj komponentów React.

## Zakazy wspólne

- Nie uruchamiaj `migrate:fresh`, `db:seed`, `demo:reset`, `make fresh` ani `make seed` na lokalnej bazie. Testy Pest używają SQLite, a `make e2e` własnej bazy `_e2e`.
- Nie edytuj `.env`. Nie twórz migracji. Nie dodawaj ani nie aktualizuj zależności.
- Nie edytuj (także tymczasowo) plików spoza tabeli „Pliki”. Nieśledzony `database/seeders/ArticleShowcaseSeeder.php` i nieśledzone pliki w `docs/` są cudze: nie dodawaj ich do indeksu.
- Git: bez `git add .`, `git add -A`, `git commit -a`, `stash`, `reset`, `rebase`, `--no-verify`, `LEFTHOOK=0`. Bez pushu i bez PR.
- TypeScript: bez `any`, `@ts-ignore`, `@ts-expect-error` i bez wyłączania reguł linta.
- Nie usuwaj i nie osłabiaj testów, nie podnoś budżetów (`bundle-budget.json`, `perf.spec.ts`), nie dodawaj `retries`, `waitForTimeout` ani `test.skip`.
- `resources/js/types/generated.d.ts` zmienia wyłącznie `make composer ARGS='types:generate'`.
- Komendy tylko przez `make`. Nie używaj hostowego PHP/Node ani gołego `docker compose run app`.

## Zależności

Brak.

```bash
git fetch origin
```

```bash
git switch -c fix/catalog-copy origin/develop
```

## Krok 0 — potwierdź stan

Brak wyniku → STOP i zgłoś.

```bash
grep -n "'title' => 'Services'\|'title' => 'Projects'" lang/pl/public.php lang/de/public.php lang/en/public.php
```

Oczekiwane: po dwa wyniki w każdym pliku.

```bash
grep -n "Przeglądaj opublikowane wpisy\|Veröffentlichte Einträge durchsuchen\|Browse the published" lang/pl/public.php lang/de/public.php lang/en/public.php
```

Oczekiwane: po dwa wyniki w każdym pliku.

Sprawdź też, że żaden test nie opiera się na starych tekstach. Tu **oczekiwany jest brak wyniku**; wynik → STOP i zgłoś.

```bash
grep -rn "Browse the published\|Przeglądaj opublikowane" tests resources/js
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `lang/pl/public.php` | 4 wartości |
| `lang/de/public.php` | 4 wartości |
| `lang/en/public.php` | 2 wartości |

## Krok 1 — zmiana tekstów

Zmiana samej kopii nie wymaga nowego testu (AGENTS.md, „Testy i raport”). Podmień wartości wewnątrz sekcji `'services' => [` i `'projects' => [`:

| Plik | Klucz | Nowa wartość |
| --- | --- | --- |
| pl | `services.title` | `Usługi` |
| pl | `services.description` | `Zobacz, w czym możemy pomóc.` |
| pl | `projects.title` | `Realizacje` |
| pl | `projects.description` | `Wybrane prace: zakres, przebieg i efekt.` |
| de | `services.title` | `Leistungen` |
| de | `services.description` | `Sehen Sie, wobei wir helfen können.` |
| de | `projects.title` | `Projekte` |
| de | `projects.description` | `Ausgewählte Arbeiten: Umfang, Ablauf und Ergebnis.` |
| en | `services.description` | `See what we can help with.` |
| en | `projects.description` | `Selected work: scope, process and result.` |

W pliku `public.php` klucz `title` występuje w wielu sekcjach. Edytuj tylko te dwie sekcje.

## Krok 2 — weryfikacja i commit

```bash
git diff --stat
```

Oczekiwane: trzy pliki, 10 wierszy dodanych i 10 usuniętych.

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make test ARGS='--filter=Public'
```

```bash
make check
```

Oczekiwane: zielone. Commit (dodaj trzy pliki po nazwie):

```
fix(i18n): translate the titles of the public catalog lists
```

## Kryteria akceptacji

- [ ] Listy PL i DE mają `h1` i `<title>` w swoim języku.
- [ ] Żaden klucz nie został dodany ani usunięty.
- [ ] `make check` zielony.

## Ograniczenia tego planu

Segment adresu (`/pl/services`) zostaje angielski. Zmiana adresów wymaga przekierowań i osobnej decyzji.

## Warunki zatrzymania

- krok 0 daje inną liczbę wyników;
- test porównujący języki wymaga zmiany kluczy;
- `make check` jest czerwony z powodu niezwiązanego ze zmianą (zgłoś wynik na czystym `develop`).

## Format raportu końcowego

1. Lista zmienionych plików i SHA commita.
2. Wynik kroku 0 (każda nazwa: znaleziona albo inna i jaka).
3. Dla każdego nowego testu: rzeczywisty komunikat czerwieni przed kodem i wynik po kodzie.
4. Każda uruchomiona komenda z rzeczywistym wynikiem (liczba testów, kod wyjścia).
5. Komendy nieuruchomione i powód. Brak uruchomienia to nie PASS.
6. Odstępstwa od planu i rzeczy zauważone poza zakresem (bez naprawiania).

## Prompt dla wykonawcy

```text
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr1-catalog-copy-plan.md w repozytorium starter. Pracuj tylko według planu.
Najważniejsze:
1. Gałąź fix/catalog-copy od origin/develop, nie od main.
2. Krok 0 przed edycją; inna liczba wyników = stop i raport.
3. Zmieniasz wyłącznie 10 wartości w lang/{pl,de,en}/public.php, w sekcjach services i projects.
4. Klucz title występuje w wielu sekcjach: sprawdź git diff przed commitem.
5. Bez zmian w React, generatorze, adresach i testach.
6. Komendy tylko przez make; bez pushu i PR.
Jeden commit: fix(i18n): translate the titles of the public catalog lists
Na końcu raport w formacie z planu.
```
