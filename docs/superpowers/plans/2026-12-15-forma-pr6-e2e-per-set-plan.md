# FORMA PR 6 — E2E dla wybranego zestawu demo

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [22 — dema branżowe](../../foundation/22-industry-demos.md), sekcja „Testy”. Kod nie był uruchamiany.

## Problem

`demo-set.spec.ts` zna tylko zestaw `neutral`, a `make e2e` nie umie zasiać innego. Każde demo wymagałoby kopii scenariusza. Nie ma też sposobu na komplet zrzutów do odbioru wizualnego.

## Wynik końcowy

- `make e2e` działa jak dziś: zestaw `neutral` i cały pakiet testów.
- `make e2e SET=forma` sieje wybrany zestaw w bazie `_e2e`, przechodzi tę samą ścieżkę (strona główna → realizacja → usługa → kontakt) w PL i EN i zapisuje zrzuty w szerokościach 360, 768 i 1440, w jasnym i ciemnym trybie.
- Nowe demo dopisuje jeden wpis w `tests/e2e/demo-journeys.ts`.

## Czego NIE robić

- Nie kopiuj `demo-set.spec.ts` i nie zmieniaj jego asercji. Zmienia się tylko źródło danych.
- Nie porównuj zrzutów z wzorcem (`toHaveScreenshot`). Wzorzec zatwierdza człowiek, a zdjęć jeszcze nie ma.
- Nie dodawaj zadania do CI. To decyzja właściciela.
- Nie zmieniaj `PrepareE2eCommand`, `compose.e2e.yaml` ani `playwright.config.ts`.
- Nie zapisuj hasła E2E w plikach.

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

PR 5 musi być w `develop`.

```bash
git fetch origin
```

```bash
git switch -c test/demo-set-e2e origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś.

```bash
grep -n "'forma' =>" config/demo.php
```

```bash
grep -n "^E2E_RUN := \|^ARGS ?=\|app:e2e-prepare --client-host=playwright\|npx playwright test \$(ARGS)" Makefile
```

Oczekiwane: 4 wyniki.

```bash
grep -n "const journeys = \[" tests/e2e/demo-set.spec.ts
```

```bash
grep -n "'slug' => 'dom-pod-lasem'\|'slug' => 'house-by-the-forest'\|'slug' => 'projekt-wnetrza'\|'slug' => 'interior-design'" database/seeders/Demo/Forma/FormaContent.php
```

Oczekiwane: 4 wyniki.

```bash
grep -n "localStorage.getItem('appearance')" resources/js/hooks/use-appearance.tsx
```

```bash
python3 -m unittest discover -s tests/ai
```

Oczekiwane: zielone przed zmianą. Zapisz liczbę testów.

## Pliki

| Plik | Zmiana |
| --- | --- |
| `tests/e2e/demo-journeys.ts` | nowy: dane zestawów |
| `tests/e2e/demo-set.spec.ts` | dane z pliku wyżej |
| `tests/e2e/demo-screens.spec.ts` | nowy: zrzuty i przepełnienie |
| `Makefile` | parametr `SET` |
| `docs/foundation/03-testing-and-quality.md` | akapit o `SET` |
| `docs/foundation/10-local-environment-deployment-and-logs.md` | ustawienia instalacji z zestawem |

---

## Krok 1 — dane zestawów

`tests/e2e/demo-journeys.ts`:

```ts
/**
 * What the shared demo specs need to know about a demo set
 * (config/demo.php): one project, one service it links to, and the pages to
 * look at. `make e2e SET=<key>` picks the set. Paths assume the E2E stack,
 * where English is the default language.
 */
export type DemoJourney = {
    readonly locale: 'en' | 'pl';
    readonly home: string;
    readonly project: string;
    readonly projectPath: string;
    readonly service: string;
    readonly servicePath: string;
    /** Further pages of the set for the screenshots. */
    readonly pages: readonly string[];
};

const demoJourneys: Readonly<Record<string, readonly DemoJourney[]>> = {
    neutral: [
        {
            locale: 'en',
            home: '/',
            project: 'Riverside office',
            projectPath: '/projects/riverside-office',
            service: 'Consulting',
            servicePath: '/services/consulting',
            pages: [],
        },
        {
            locale: 'pl',
            home: '/pl',
            project: 'Biuro nad rzeką',
            projectPath: '/pl/projects/biuro-nad-rzeka',
            service: 'Doradztwo',
            servicePath: '/pl/services/doradztwo',
            pages: [],
        },
    ],
    forma: [
        {
            locale: 'en',
            home: '/',
            project: 'House by the forest, 186 m²',
            projectPath: '/projects/house-by-the-forest',
            service: 'Interior design',
            servicePath: '/services/interior-design',
            pages: ['/studio', '/contact'],
        },
        {
            locale: 'pl',
            home: '/pl',
            project: 'Dom pod lasem, 186 m²',
            projectPath: '/pl/projects/dom-pod-lasem',
            service: 'Projekt wnętrza',
            servicePath: '/pl/services/projekt-wnetrza',
            pages: ['/pl/studio', '/pl/kontakt'],
        },
    ],
};

/** Set chosen with `make e2e SET=<key>`; undefined in the full suite. */
export const chosenDemoSet = process.env.E2E_DEMO_SET || undefined;

export const demoSet = chosenDemoSet ?? 'neutral';

export function journeysOf(set: string): readonly DemoJourney[] {
    const journeys = demoJourneys[set];

    if (!journeys) {
        throw new Error(
            `No journey for the demo set "${set}" in demo-journeys.ts.`,
        );
    }

    return journeys;
}
```

## Krok 2 — `demo-set.spec.ts`

1. Import: `import { demoSet, journeysOf } from './demo-journeys';`.
2. Zamień komentarz i tablicę `journeys` na:

```ts
/**
 * The path every industry site depends on: home → project → service →
 * contact, in the same tab, in both languages of the demo set. The full suite
 * runs it on the neutral set (PrepareE2eCommand seeds its catalog and the
 * portfolio section), `make e2e SET=<key>` on a chosen one.
 */
const contactLabels = {
    en: { contact: 'Talk to us about your project', send: 'Send message' },
    pl: {
        contact: 'Porozmawiaj z nami o swoim projekcie',
        send: 'Wyślij wiadomość',
    },
} as const;
```

3. Nagłówek `describe` i pętli:

```ts
test.describe(`catalog journey of the ${demoSet} demo set`, () => {
    for (const journey of journeysOf(demoSet)) {
        const { contact, send } = contactLabels[journey.locale];
        const alternate =
            journey.locale === 'en' ? /hreflang="pl"/i : /hreflang="en"/i;
```

4. W treści testu zamień `journey.alternate` na `alternate`, `journey.contact` na `contact`, `journey.send` na `send`. Reszta bez zmian.

## Krok 3 — `demo-screens.spec.ts`

```ts
import { expect, test } from '@playwright/test';
import { chosenDemoSet, journeysOf } from './demo-journeys';

/**
 * Screenshots for the visual review of a chosen demo set, plus the two
 * defects a script can see: a page wider than the screen and an image that
 * did not load. Defines no tests in the full suite.
 */
const widths = [360, 768, 1440] as const;
const schemes = ['light', 'dark'] as const;

for (const journey of chosenDemoSet ? journeysOf(chosenDemoSet) : []) {
    const prefix = journey.locale === 'pl' ? '/pl' : '';
    const paths = [
        journey.home,
        `${prefix}/projects`,
        journey.projectPath,
        `${prefix}/services`,
        journey.servicePath,
        ...journey.pages,
    ];

    for (const scheme of schemes) {
        for (const width of widths) {
            test(`${journey.locale} ${scheme} ${width}px`, async ({
                page,
            }, testInfo) => {
                await page.addInitScript((value) => {
                    localStorage.setItem('appearance', value);
                }, scheme);
                await page.emulateMedia({
                    colorScheme: scheme,
                    reducedMotion: 'reduce',
                });
                await page.setViewportSize({ width, height: 900 });

                for (const [index, path] of paths.entries()) {
                    await page.goto(path);
                    await expect(
                        page.getByRole('heading', { level: 1 }),
                    ).toBeVisible();

                    // Lazy images load only when they come near the viewport.
                    for (const image of await page.locator('main img').all()) {
                        await image.scrollIntoViewIfNeeded();
                        await expect
                            .poll(
                                () =>
                                    image.evaluate(
                                        (element) =>
                                            element instanceof
                                                HTMLImageElement &&
                                            element.naturalWidth > 0,
                                    ),
                                { message: `image on ${path}` },
                            )
                            .toBe(true);
                    }

                    const overflow = await page.evaluate(
                        () =>
                            document.documentElement.scrollWidth -
                            document.documentElement.clientWidth,
                    );
                    expect
                        .soft(overflow, `${path} is wider than the screen`)
                        .toBeLessThanOrEqual(0);

                    await page.evaluate(() => window.scrollTo(0, 0));
                    await page.screenshot({
                        path: testInfo.outputPath(
                            `${index + 1}${path.replaceAll('/', '-')}.png`,
                        ),
                        fullPage: true,
                    });
                }
            });
        }
    }
}
```

## Krok 4 — `Makefile`

1. Pod `ARGS ?=` dodaj:

```make
# `make e2e SET=forma` seeds that demo set (config/demo.php) instead of the
# suite's data and runs only the demo specs, which need no accounts.
SET ?=
ifeq ($(SET),)
E2E_SEED = $(E2E_RUN) php artisan migrate:fresh --force --no-interaction \
	&& $(E2E_RUN) php artisan cache:clear --no-interaction \
	&& $(E2E_RUN) php artisan app:e2e-prepare --client-host=playwright --no-interaction
E2E_SPECS =
else
E2E_SET_RUN = $(E2E_COMPOSE) run --rm --no-deps -e APP_ENV=local -e DEMO_SEEDER=$(SET) app
E2E_SEED = $(E2E_SET_RUN) php artisan cache:clear --no-interaction \
	&& $(E2E_SET_RUN) php artisan migrate:fresh --force --seed --no-interaction \
	&& $(E2E_SET_RUN) php artisan cache:clear --no-interaction
E2E_SPECS = demo-set.spec.ts demo-screens.spec.ts --project=chromium --no-deps
endif
```

2. W celu `e2e` zamień trzy linie z `$(E2E_RUN) php artisan …` i linię Playwrighta na:

```make
	&& $(E2E_SEED) \
	&& $(E2E_COMPOSE) exec -T -e E2E_PASSWORD -e E2E_DEMO_SET=$(SET) playwright npx playwright test $(E2E_SPECS) $(ARGS); \
```

3. W opisie celu po `ARGS='--grep nazwa'` dopisz `, SET=forma: tylko zestaw demo`.

Wcięcia w regule muszą być tabulatorami.

Cel kasuje tabele wyłącznie w bazie `_e2e`: `E2E_COMPOSE` zawiera `compose.e2e.yaml` z `DB_DATABASE: …_e2e`. Zanim go uruchomisz, sprawdź to:

```bash
make -n e2e SET=forma
```

Każda linia z `migrate:fresh` musi zawierać `-f compose.e2e.yaml`. Jeśli nie zawiera → STOP, nie uruchamiaj.

## Krok 5 — dokumentacja

W `docs/foundation/03-testing-and-quality.md`, przy opisie E2E:

```markdown
`make e2e SET=<zestaw>` sieje zestaw demo z `config/demo.php` w bazie `_e2e`, przechodzi ścieżkę strona główna → realizacja → usługa → kontakt i zapisuje zrzuty 360/768/1440 w obu trybach (`test-results/`). Dane zestawu: `tests/e2e/demo-journeys.ts`. Uruchamiane ręcznie przed publikacją dema; w CI działa wersja dla zestawu `neutral`, a każdy zestaw sprawdza `DemoSetsTest`.
```

W `docs/foundation/10-local-environment-deployment-and-logs.md`, w sekcji „Publiczne demo (fala 7.1)”, po pierwszym akapicie:

```markdown
Instalacja z zestawem branżowym ma dodatkowo `DEMO_SEEDER=<zestaw>`, języki zestawu (np. `APP_PUBLIC_LOCALES=pl,en`, `APP_PUBLIC_DEFAULT=pl`, `APP_PUBLIC_FALLBACK=pl`) i `DEMO_IMAGES_PATH` z katalogiem zdjęć poza release'em (np. `shared/demo-images`, podkatalog na zestaw). Jedna instalacja pokazuje jeden zestaw. Nowe zdjęcia są widoczne po `demo:reset`.
```

## Krok 6 — weryfikacja i commit

```bash
make npm ARGS='run check:fix'
```

`check:fix` nie obejmuje `tests/e2e`; formatowanie tych plików zgłosi `make check`.

```bash
python3 -m unittest discover -s tests/ai
```

Oczekiwane: ta sama liczba testów co w kroku 0, zielone.

```bash
make e2e SET=forma
```

Oczekiwane: 2 testy ścieżki i 12 testów zrzutów, kod wyjścia 0.

```bash
make e2e
```

Oczekiwane: cały pakiet zielony, żadnego testu `demo-screens`.

```bash
make check
```

Commit:

```
test(e2e): run the demo journey and screenshots for a chosen set
```

## Kryteria akceptacji

- [ ] `make e2e` bez `SET` wykonuje te same testy co przed zmianą.
- [ ] `make e2e SET=forma` daje 84 zrzuty (7 stron × 2 języki × 3 szerokości × 2 tryby).
- [ ] `make e2e SET=nieznany` kończy się błędem `Unknown demo set`.
- [ ] Lokalna baza deweloperska jest nietknięta.

## Ograniczenia tego planu

- Zrzuty nie sprawdzają urody. Ocena według 8 osi design-craft należy do człowieka.
- Zasiew w E2E używa angielskiego jako domyślnego. Wariant z polskim językiem domyślnym sprawdza test w `DemoSetsTest`, na zestawie `neutral`.
- Pliki mediów E2E trafiają do tego samego wolumenu `storage` co lokalne, jak dziś przy zestawie `neutral`.

## Warunki zatrzymania

- `make -n` pokazuje `migrate:fresh` bez `compose.e2e.yaml`;
- test w `tests/ai` wymaga zmiany asercji;
- strona jest szersza niż ekran albo obraz się nie ładuje: to wada motywu lub treści, więc zgłoś stronę, szerokość i zrzut;
- test przechodzi tylko po powtórzeniu.

## Format raportu końcowego

1. Lista zmienionych plików i SHA commita.
2. Wynik kroku 0 (każda nazwa: znaleziona albo inna i jaka).
3. Dla każdego nowego testu: rzeczywisty komunikat czerwieni przed kodem i wynik po kodzie.
4. Każda uruchomiona komenda z rzeczywistym wynikiem (liczba testów, kod wyjścia).
5. Komendy nieuruchomione i powód. Brak uruchomienia to nie PASS.
6. Odstępstwa od planu i rzeczy zauważone poza zakresem (bez naprawiania).

## Prompt dla wykonawcy

```text
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr6-e2e-per-set-plan.md w repozytorium starter. Wymaga scalonego PR 5.
Najważniejsze:
1. Gałąź test/demo-set-e2e od origin/develop.
2. Przed pierwszym uruchomieniem sprawdź make -n e2e SET=forma: każde migrate:fresh musi mieć compose.e2e.yaml.
3. Asercje demo-set.spec.ts zostają; zmienia się tylko źródło danych.
4. SSR zapisuje atrybut jako hrefLang: wyrażenia zachowują flagę i.
5. Link kontaktu otwiera formularz w dialogu i nie zmienia adresu.
6. Bez toHaveScreenshot, waitForTimeout, retries i test.skip.
7. W Makefile tabulatory, nie spacje.
8. Wada wyglądu = raport ze zrzutem, nie poprawka motywu w tym PR.
Jeden commit: test(e2e): run the demo journey and screenshots for a chosen set
Bez pushu i PR. Na końcu raport w formacie z planu.
```
