# FORMA PR 2 — kompozycje w jednym miejscu

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [22 — dema branżowe](../../foundation/22-industry-demos.md), sekcja „Kompozycje”. Kod powstał na podstawie odczytu repozytorium i nie był uruchamiany.

## Problem

Wygląd kompozycji (`App\Enums\VisualDirection`) jest rozproszony. Siedem plików ekranów porównuje `direction === '…'`, a siedem prymitywów ma klasy `[[data-direction=…]_&]:…`. Nowa kompozycja oznacza edycję do czternastu plików, choć najczęściej składa się z wariantów, które już istnieją.

## Wynik końcowy

- `resources/js/design-system/compositions.ts`: jedna typowana mapa „kompozycja → warianty ekranów”. Brak wpisu dla przypadku enum to błąd kompilacji.
- `resources/css/compositions/{nazwa}.css`: tokeny i reguły jednej kompozycji w jednym pliku.
- Ekrany pytają o **wariant** (`composition.projectList === 'covers'`), nie o nazwę kompozycji.
- Prymitywy mają stałe haki `data-slot`, bez nazw kompozycji.
- Arkusz kompozycji ładuje tylko motyw, który jej używa: `@import '../compositions/editorial.css';` na początku `resources/css/themes/{motyw}.css`. Wspólny `app.css` maleje.
- Nowa kompozycja z istniejących wariantów = przypadek enum + wpis w mapie + plik CSS.
- **Wygląd wszystkich czterech kompozycji pozostaje bez zmian.**

## Czego NIE robić

- Nie zmieniaj układu, odstępów, tekstów ani kolejności elementów. To refaktoryzacja.
- Nie dodawaj przypadku enum ani motywu.
- Nie usuwaj hooka `use-visual-direction.ts`: mockuje go `welcome.sections.test.tsx`, a nowy hook z niego korzysta. Nie zmieniaj tego testu.
- Nie dodawaj publicznych propsów prymitywów. `data-slot` to hak CSS, nie API.
- Nie importuj kompozycji w `app.css` i nie dodawaj ich do `input` w `vite.config.ts`. Krytyczny CSS ma dziś 21,66 KB gzip przy limicie 22 KB (lokalny build z 2026-12-15); w `app.css` każda nowa kompozycja zbliżałaby go do limitu. Vite wkleja `@import` do arkusza motywu, więc nie ma dodatkowego żądania.
- Nie dodawaj importu do istniejących motywów: wszystkie używają kompozycji domyślnej, która nie ma arkusza.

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

Brak (niezależny od PR 1).

```bash
git fetch origin
```

```bash
git switch -c refactor/composition-registry origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś.

```bash
grep -rln "useVisualDirection()" resources/js --include=*.tsx
```

Oczekiwane dokładnie 7 plików: `components/home/home-sections.tsx`, `components/content/quote-cta.tsx`, `pages/public/projects/index.tsx`, `pages/public/projects/show.tsx`, `pages/public/services/index.tsx`, `pages/public/services/show.tsx`, `pages/welcome.tsx`. Inna lista → STOP.

```bash
grep -rln "data-direction=" resources/js/design-system/primitives
```

Oczekiwane dokładnie 7 plików: `hero`, `card`, `surface`, `footer`, `header-utility`, `button`, `mobile-nav-panel`. Inna lista → STOP.

```bash
grep -n "^\[data-direction=" resources/css/app.css
```

Oczekiwane 3 wyniki: editorial, industrial, professional.

```bash
grep -n "export type VisualDirection" resources/js/types/generated.d.ts
```

```bash
grep -n 'data-slot="button"' resources/js/design-system/primitives/button.tsx
```

```bash
grep -n "<a\|<InertiaLink" resources/js/design-system/primitives/nav-item-link.tsx
```

Ostatnia komenda potwierdza, że pozycja menu mobilnego renderuje element `a`.

## Pliki

| Plik | Zmiana |
| --- | --- |
| `resources/js/design-system/compositions.ts` | nowy: mapa wariantów |
| `resources/js/lib/compositions.test.ts` | nowy: test kontraktu |
| `resources/js/hooks/use-composition.ts` | nowy: hook |
| `resources/js/hooks/use-visual-direction.ts` | typ z enum zamiast ręcznej unii |
| `resources/js/types/global.d.ts` | typ z enum zamiast ręcznej unii |
| `resources/css/compositions/editorial.css`, `industrial.css`, `professional.css` | nowe |
| `resources/css/app.css` | usunięte 3 bloki tokenów |
| 7 ekranów z kroku 0 | warunki na wariant |
| 7 prymitywów z kroku 0 | `data-slot` zamiast klas z nazwą kompozycji |
| `docs/foundation/05-design-system-and-frontend.md` | akapit w ADR-029 |

---

## Krok 1 — test kontraktu (najpierw)

`resources/js/lib/compositions.test.ts`:

```ts
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vite-plus/test';
import { compositions } from '@/design-system/compositions';

const root = process.cwd();

function sources(directory: string): string[] {
    return readdirSync(join(root, directory), {
        recursive: true,
        encoding: 'utf8',
    })
        .filter((file) => /\.tsx?$/.test(file) && !file.includes('.test.'))
        .map((file) => join(directory, file));
}

describe('compositions', () => {
    it('declares tokens and rules of every composition in its own stylesheet', () => {
        const app = readFileSync(join(root, 'resources/css/app.css'), 'utf8');
        // The theme that uses a composition imports it; app.css stays small.
        expect(app).not.toContain('data-direction');

        for (const name of Object.keys(compositions)) {
            if (name === 'default') {
                continue;
            }

            const file = `resources/css/compositions/${name}.css`;
            expect(existsSync(join(root, file)), file).toBe(true);
            expect(readFileSync(join(root, file), 'utf8')).toContain(
                `html[data-direction='${name}']`,
            );
        }
    });

    it('keeps composition names out of screens and primitives', () => {
        const offenders = [
            'resources/js/pages',
            'resources/js/components',
            'resources/js/design-system/primitives',
        ]
            .flatMap(sources)
            .filter((file) =>
                /data-direction|useVisualDirection/.test(
                    readFileSync(join(root, file), 'utf8'),
                ),
            );

        expect(offenders).toEqual([]);
    });
});
```

```bash
make npm ARGS='exec -- vp test --dom resources/js/lib/compositions.test.ts'
```

Test leży w `resources/js/lib`, a nie obok mapy, bo `npm run test:ui` (i CI) uruchamia tylko `primitives`, `pages`, `i18n` i `lib`.

Oczekiwana czerwień: plik testu nie ładuje się, bo `@/design-system/compositions` nie istnieje. Po kroku 2 pierwszy test jest czerwony, bo `app.css` zawiera `data-direction`, a drugi wypisuje 14 plików z kroku 0.

## Krok 2 — mapa i hook

`resources/js/design-system/compositions.ts`:

```ts
/**
 * What each composition (`App\Enums\VisualDirection`) chooses on the public
 * screens. Screens ask for a variant, never for the name of a composition,
 * so a new composition built from existing variants is one enum case, one
 * entry here and one stylesheet in `resources/css/compositions`. A new
 * variant is a design system decision (ADR-019).
 */
export type Composition = {
    /** `overlay`: photo behind the copy and the header, when there is one. */
    hero: 'split' | 'overlay';
    /** Projects on the home page. */
    portfolio: 'tiles' | 'covers';
    projectList: 'text-cards' | 'cover-cards' | 'numbered-cover-cards' | 'covers';
    projectDetail: 'column' | 'split' | 'numbered-cards';
    serviceList:
        | 'text-cards'
        | 'numbered-cover-cards'
        | 'numbered-feature'
        | 'numbered-beside-lead';
    serviceDetail: 'column' | 'split';
    /** Call for a quote that closes the catalog pages. */
    quoteCta: 'none' | 'default' | 'inverted';
};

export const compositions: Record<App.Enums.VisualDirection, Composition> = {
    default: {
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'text-cards',
        projectDetail: 'column',
        serviceList: 'text-cards',
        serviceDetail: 'column',
        quoteCta: 'none',
    },
    editorial: {
        hero: 'overlay',
        portfolio: 'covers',
        projectList: 'covers',
        projectDetail: 'split',
        serviceList: 'numbered-feature',
        serviceDetail: 'split',
        quoteCta: 'none',
    },
    industrial: {
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'numbered-cover-cards',
        projectDetail: 'numbered-cards',
        serviceList: 'numbered-cover-cards',
        serviceDetail: 'column',
        quoteCta: 'inverted',
    },
    professional: {
        hero: 'split',
        portfolio: 'tiles',
        projectList: 'cover-cards',
        projectDetail: 'column',
        serviceList: 'numbered-beside-lead',
        serviceDetail: 'column',
        quoteCta: 'default',
    },
};
```

`resources/js/hooks/use-visual-direction.ts` (cały plik):

```ts
import { usePage } from '@inertiajs/react';

/**
 * Name of the composition of the active theme (`Theme::layout()`). Screens
 * use `useComposition()`; CSS applies through `data-direction`.
 */
export function useVisualDirection(): App.Enums.VisualDirection {
    return usePage().props.direction;
}
```

`resources/js/hooks/use-composition.ts`:

```ts
import {
    compositions,
    type Composition,
} from '@/design-system/compositions';
import { useVisualDirection } from '@/hooks/use-visual-direction';

/** Variants the active composition chooses on the public screens. */
export function useComposition(): Composition {
    return compositions[useVisualDirection()];
}
```

W `resources/js/types/global.d.ts` zamień unię na:

```ts
            direction: App.Enums.VisualDirection;
```

## Krok 3 — ekrany

W każdym z 7 plików zamień import na `import { useComposition } from '@/hooks/use-composition';` i wykonaj zamiany. JSX wewnątrz gałęzi pozostaje bez zmian.

| Plik | Było | Ma być |
| --- | --- | --- |
| `home-sections.tsx`, `HeroSection` | `useVisualDirection() === 'editorial' && image !== null` | `useComposition().hero === 'overlay' && image !== null` |
| `home-sections.tsx`, `PortfolioSection` | `const direction = useVisualDirection();` | `const { portfolio } = useComposition();` |
| jw. | `direction === 'editorial' ?` | `portfolio === 'covers' ?` |
| `quote-cta.tsx` | `const direction = useVisualDirection();` | `const { quoteCta } = useComposition();` |
| jw. | `(direction !== 'industrial' && direction !== 'professional') \|\|` | `quoteCta === 'none' \|\|` |
| jw. | `direction === 'professional'` | `quoteCta === 'default'` |
| `projects/index.tsx` | `const direction = useVisualDirection();` | `const { projectList } = useComposition();` |
| jw. | `direction === 'editorial' ?` | `projectList === 'covers' ?` |
| jw. | `direction === 'industrial' \|\| direction === 'professional' ?` | `projectList === 'numbered-cover-cards' \|\| projectList === 'cover-cards' ?` |
| jw. (w karcie) | `direction === 'industrial' &&` | `projectList === 'numbered-cover-cards' &&` |
| `projects/show.tsx` | `const direction = useVisualDirection();` | `const { projectDetail } = useComposition();` |
| jw. | `direction === 'editorial' ?` / `direction === 'industrial' ?` | `projectDetail === 'split' ?` / `projectDetail === 'numbered-cards' ?` |
| `services/index.tsx` | `const direction = useVisualDirection();` | `const { serviceList } = useComposition();` |
| jw. | `direction !== 'professional' &&` | `serviceList !== 'numbered-beside-lead' &&` |
| jw. | `direction === 'editorial' ?` | `serviceList === 'numbered-feature' ?` |
| jw. | `direction === 'professional' ?` | `serviceList === 'numbered-beside-lead' ?` |
| jw. | `direction === 'industrial' ?` | `serviceList === 'numbered-cover-cards' ?` |
| `services/show.tsx` | `const direction = useVisualDirection();` i `direction === 'editorial' ?` | `const { serviceDetail } = useComposition();` i `serviceDetail === 'split' ?` |
| `welcome.tsx` | `const direction = useVisualDirection();` i `direction === 'editorial' &&` | `const { hero } = useComposition();` i `hero === 'overlay' &&` |

Popraw komentarz nad `QuoteCta`: „Renders nothing when the composition has no quote CTA or when the site has neither an email nor a phone number.”

## Krok 4 — prymitywy

Usuń wszystkie klasy zaczynające się od `[[data-direction=` i dodaj haki:

| Plik | Hak |
| --- | --- |
| `hero.tsx` | `data-slot="hero-glow"` na `<span aria-hidden="true">` z klasą `bg-brand-glow` |
| `card.tsx` | bez zmian (`data-slot="card"` istnieje) |
| `surface.tsx` | na `<Component`: `data-slot="surface"` i `data-radius={radius}` |
| `footer.tsx` | `data-slot="footer-wordmark"` na `<p aria-hidden="true">` z nazwą marki; klasa `hidden` zostaje; komentarz nad nim: „Large closing wordmark, shown only by compositions that ask for it.” |
| `header-utility.tsx` | bez zmian (`data-slot="site-header"` istnieje, pasek nad zdjęciem celowo go nie ma) |
| `button.tsx` | bez zmian (`data-slot` i `data-variant` istnieją) |
| `mobile-nav-panel.tsx` | `data-slot="mobile-nav-panel"` na `<DialogPrimitive.Content`; `data-slot="mobile-nav"` na `<nav aria-label={title}` |

W `mobile-nav-panel.tsx` usuń cały drugi argument `cn(...)`, bo składa się wyłącznie z klas kompozycji. Jeśli TypeScript odrzuci `data-radius` na `Component`, STOP i zgłoś; nie rzutuj typów.

## Krok 5 — arkusze kompozycji

Selektor to `html[data-direction='…']`. Arkusz motywu ładuje się po `app.css`, a tokeny motywu (`html[data-theme='…']`, ta sama specyficzność) są w `<style>` jeszcze niżej, więc motyw nadal wygrywa. Nie używaj `:root[...]`, bo przebiłoby motyw.

`--tw-shadow` zamiast `box-shadow: none`: focus ring przycisku też jest cieniem i musi zostać.

`resources/css/compositions/editorial.css`:

```css
/*
 * Editorial: magazine feel. Light display headings, full-bleed photos, loose
 * rhythm, sharp corners. Screen variants: design-system/compositions.ts.
 */
html[data-direction='editorial'] {
    --font-heading: 'Fraunces', ui-serif, Georgia, Cambria, serif;
    --radius: 0.125rem;
    --control-radius: var(--radius);
    --heading-display-weight: 300;
    --heading-weight: 400;
    --heading-tracking: -0.03em;
    --heading-page-size: 3rem;
    --heading-page-size-sm: 4.5rem;
    --heading-page-leading: 1.02;
    --section-scale: 1.5;
}

html[data-direction='editorial'] [data-slot='card'],
html[data-direction='editorial'] [data-slot='surface'][data-radius='lg'] {
    border-radius: var(--radius-sm);
}

html[data-direction='editorial'] [data-slot='site-header'] {
    border-color: transparent;
}

html[data-direction='editorial'] [data-slot='footer-wordmark'] {
    display: block;
    font-size: clamp(3rem, 13vw, 11rem);
    font-weight: var(--heading-display-weight, 300);
}

/* The menu on small screens covers the page, its entries set as headings. */
html[data-direction='editorial'] [data-slot='mobile-nav-panel'] {
    --tw-shadow: 0 0 transparent;

    max-width: none;
    padding: 2rem;
}

html[data-direction='editorial'] [data-slot='mobile-nav'] > ul > li > a {
    border-radius: 0;
    padding-inline: 0;
    font-family: var(--font-heading);
    font-size: var(--text-4xl);
    line-height: var(--text-4xl--line-height);
    font-weight: var(--heading-display-weight, 300);
    text-underline-offset: 8px;
}

html[data-direction='editorial'] [data-slot='mobile-nav'] > ul > li > a:hover {
    background-color: transparent;
    text-decoration-line: underline;
}
```

`resources/css/compositions/industrial.css`:

```css
/*
 * Industrial: contractor feel. Condensed uppercase headings, tight rhythm,
 * square corners, heavy rules. Screen variants: design-system/compositions.ts.
 */
html[data-direction='industrial'] {
    --font-heading: 'Barlow Condensed', ui-sans-serif, system-ui, sans-serif;
    --font-sans: 'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif;
    --radius: 0rem;
    --control-radius: 0rem;
    --heading-display-weight: 700;
    --heading-weight: 600;
    --heading-tracking: 0.01em;
    --heading-transform: uppercase;
    --heading-page-size: 2.5rem;
    --heading-page-size-sm: 3.75rem;
    --heading-page-leading: 1;
    --section-scale: 0.75;
}

html[data-direction='industrial'] [data-slot='card'] {
    --tw-shadow: 0 0 transparent;

    border-width: 2px;
    border-color: var(--foreground);
    border-radius: 0;
}

html[data-direction='industrial'] [data-slot='surface'][data-radius='lg'] {
    border-radius: 0;
}

html[data-direction='industrial'] [data-slot='site-header'] {
    border-bottom-width: 2px;
    border-color: var(--foreground);
}

html[data-direction='industrial'] [data-slot='hero-glow'] {
    display: none;
}

/* Only the drop shadow goes; the focus ring is a separate shadow layer. */
html[data-direction='industrial'] [data-slot='button'] {
    --tw-shadow: 0 0 transparent;
}

html[data-direction='industrial']
    [data-slot='button'][data-variant='outline'] {
    border-width: 2px;
    border-color: var(--foreground);
}
```

`resources/css/compositions/professional.css`:

```css
/*
 * Professional: advisory feel. Calm geometric headings, soft corners, even
 * rhythm. Screen variants: design-system/compositions.ts.
 */
html[data-direction='professional'] {
    --font-heading: 'Manrope', ui-sans-serif, system-ui, sans-serif;
    --radius: 0.5rem;
    --control-radius: 0.5rem;
    --heading-display-weight: 700;
    --heading-weight: 600;
    --heading-tracking: -0.02em;
    --heading-page-size: 2.25rem;
    --heading-page-size-sm: 3.25rem;
    --heading-page-leading: 1.1;
    --section-scale: 1;
}

html[data-direction='professional'] [data-slot='hero-glow'] {
    display: none;
}
```

Z `resources/css/app.css` usuń trzy bloki `[data-direction='…'] { … }` razem z komentarzami nad nimi („Compositions…”, „Industrial:…”, „Professional:…”). Blok `.dark` pod nimi zostaje: `ThemeStylesheet::baseTokens()` czyta ten plik wyrażeniem regularnym.

## Krok 6 — dokumentacja

W `docs/foundation/05-design-system-and-frontend.md`, ADR-029, zamień początek ostatniego akapitu „Kompozycje `editorial`, `industrial` i `professional` zostają w prymitywach i `app.css` jako opcja motywu” na:

```markdown
Kompozycje `editorial`, `industrial` i `professional` są opcją motywu. Warianty ekranów wybiera mapa [compositions.ts](../../resources/js/design-system/compositions.ts), a tokeny i reguły ma plik `resources/css/compositions/{nazwa}.css`, który wskazuje prymitywy przez `data-slot`; importuje go arkusz motywu, który zwraca tę kompozycję z `layout()`
```

Reszta zdania (od nawiasu „żaden wbudowany ich nie używa”) zostaje.

## Krok 7 — weryfikacja i commit

```bash
make npm ARGS='run check:fix'
```

Przejrzyj `git status --short`: fixer mógł zmienić tylko pliki z tabeli. Inny zmieniony plik → zgłoś i nie dodawaj go do commita.

```bash
make npm ARGS='exec -- vp test --dom resources/js/lib/compositions.test.ts resources/js/pages/welcome.sections.test.tsx'
```

```bash
make npm ARGS='run types:check'
```

```bash
make npm ARGS='run check:ui-contract'
```

```bash
make npm ARGS='run build'
```

```bash
make npm ARGS='run check:budget'
```

Krytyczny CSS ma spaść poniżej 21,66 KB (stan przed zmianą). Wzrost → STOP i podaj pomiar.

```bash
make test ARGS='--filter=ThemeDirectionTest'
```

```bash
make check
```

```bash
make e2e
```

Commit:

```
refactor(ui): keep each composition in one map entry and stylesheet
```

## Kryteria akceptacji

- [ ] `data-direction` i `useVisualDirection` nie występują w ekranach, komponentach ani prymitywach.
- [ ] Usunięcie wpisu z `compositions` powoduje błąd `types:check`.
- [ ] Pięć wbudowanych motywów (kompozycja domyślna) wygląda jak wcześniej na home, listach i szczegółach katalogu, w menu mobilnym i stopce (porównuje człowiek).
- [ ] Panel administracyjny nie zmienia wyglądu.
- [ ] W raporcie: rozmiar krytycznego CSS przed zmianą i po niej.
- [ ] Budżet CSS i JS bez podnoszenia progów.

## Ograniczenia tego planu

- Testy jednostkowe nie mierzą wyglądu. Żaden wbudowany motyw nie używa kompozycji innej niż domyślna, więc `editorial` zobaczysz dopiero z motywem FORMY (PR 4), a `industrial` i `professional` z pierwszym motywem, który ich użyje.
- Projekt klienta z własnym motywem i `layout()` innym niż domyślny musi po aktualizacji startera dodać `@import` swojej kompozycji. Wpisz to w opis PR.
- Reguły kompozycji są poza warstwami Tailwind, więc wygrywają z klasami narzędziowymi. Tak samo działają arkusze motywów.

## Warunki zatrzymania

- lista plików w kroku 0 jest inna;
- krytyczny CSS rośnie zamiast maleć;
- test wymaga zmiany `welcome.sections.test.tsx`;
- ten sam test jest czerwony po dwóch próbach.

## Format raportu końcowego

1. Lista zmienionych plików i SHA commita.
2. Wynik kroku 0 (każda nazwa: znaleziona albo inna i jaka).
3. Dla każdego nowego testu: rzeczywisty komunikat czerwieni przed kodem i wynik po kodzie.
4. Każda uruchomiona komenda z rzeczywistym wynikiem (liczba testów, kod wyjścia).
5. Komendy nieuruchomione i powód. Brak uruchomienia to nie PASS.
6. Odstępstwa od planu i rzeczy zauważone poza zakresem (bez naprawiania).

## Prompt dla wykonawcy

```text
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr2-composition-registry-plan.md w repozytorium starter. To refaktoryzacja: wygląd ma się nie zmienić.
Najważniejsze:
1. Gałąź refactor/composition-registry od origin/develop.
2. Krok 0: dokładnie 7 ekranów i 7 prymitywów; inna lista = stop.
3. Selektory arkuszy to html[data-direction='…'], nigdy :root[…] (przebiłoby motyw).
4. Cień usuwasz przez --tw-shadow, nie box-shadow: none (zniknąłby focus ring).
5. Nie usuwaj use-visual-direction.ts i nie zmieniaj welcome.sections.test.tsx.
6. W JSX zmieniasz tylko warunki, nie zawartość gałęzi.
7. Po wklejeniu kodu uruchom check:fix; przed oceną wyglądu make npm ARGS='run build'.
8. app.css nie importuje kompozycji; krytyczny CSS ma zmaleć.
9. Test kontraktu leży w resources/js/lib (tam sięga test:ui).
Jeden commit: refactor(ui): keep each composition in one map entry and stylesheet
Bez pushu i PR. Na końcu raport w formacie z planu.
```
