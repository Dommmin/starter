# FORMA PR 4 — motyw `forma`

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [22 — dema branżowe](../../foundation/22-industry-demos.md) i [23 — brief FORMY](../../foundation/23-forma-brief.md). Kod nie był uruchamiany. Kontrast palety policzono osobnym skryptem według wzoru z `ThemeContrastTest`; rozstrzyga test.

## Problem

Żaden wbudowany motyw nie używa kompozycji `editorial`, a fonty da się dziś dodać tylko w `vite.config.ts`. Tam trafiają do wspólnego arkusza liczonego w krytycznym CSS (21,66 KB z 22 KB, średnio 0,26 KB na rodzinę), więc dwa nowe kroje przekroczyłyby budżet, a przeglądarka każdej strony klienta dostawałaby definicje fontów cudzego dema.

## Wynik końcowy

- Motyw `forma`: kompozycja `editorial`, zieleń lakieru na chłodnej bieli, Jost w nagłówkach, Hanken Grotesk w tekście, podziałka nad stopką.
- Fonty motywu leżą w `resources/fonts/forma/` i są zadeklarowane w `resources/css/themes/forma.css`. Ładuje je tylko strona z tym motywem. `vite.config.ts` bez zmian.
- Testy motywów biorą listę z `ThemeRegistry`, więc kolejny motyw nie wymaga edycji trzech list.

## Czego NIE robić

- Nie edytuj `vite.config.ts`, `app.css`, `compositions.ts` ani arkuszy w `resources/css/compositions/`.
- Nie dodawaj przypadku do `VisualDirection`.
- Nie zmieniaj wartości palety bez czerwonego testu kontrastu. Gdy test jest czerwony, zgłoś parę i wynik.
- Nie dodawaj innych dekoracji niż w planie: ten motyw ma być spokojny.
- W regułach CSS wskazuj tylko `data-slot`, nigdy klasy Tailwind.
- Nie dopisuj motywu do `SHOWCASE_THEMES`, README ani pomocy komend. Nazwa dema nie wchodzi do kodu aplikacji.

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

PR 2 musi być w `develop`.

```bash
git fetch origin
```

```bash
git switch -c feat/forma-theme origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś.

```bash
grep -n "html\[data-direction='editorial'\]" resources/css/compositions/editorial.css
```

```bash
grep -n "footer-wordmark" resources/js/design-system/primitives/footer.tsx
```

```bash
grep -rn 'data-slot="site-footer"' resources/js/design-system/primitives
```

```bash
grep -n "'studio', 'ocean', 'purple', 'holiday', 'glass'" tests/Feature/Themes/ThemeContrastTest.php tests/Feature/Themes/ThemeSelectionTest.php
```

Oczekiwane: 3 wyniki w pierwszym pliku i 1 w drugim.

```bash
grep -n "'glass' => \[" lang/pl/admin.php lang/en/admin.php lang/de/admin.php
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `app/Themes/FormaTheme.php` | nowy |
| `resources/css/themes/forma.css` | nowy |
| `resources/fonts/forma/*.woff2` (10), `OFL-Jost.txt`, `OFL-HankenGrotesk.txt` | nowe |
| `lang/pl/admin.php`, `lang/en/admin.php`, `lang/de/admin.php` | nazwa i opis motywu |
| `tests/Feature/Themes/ThemeAssetsTest.php` | nowy |
| `tests/Feature/Themes/ThemeContrastTest.php`, `ThemeSelectionTest.php` | lista z rejestru |
| `docs/foundation/05-design-system-and-frontend.md` | akapit o fontach motywu w ADR-029 |

---

## Krok 1 — testy (najpierw)

`tests/Feature/Themes/ThemeAssetsTest.php`:

```php
<?php

use App\Enums\VisualDirection;
use App\Themes\ThemeRegistry;

test('every theme ships a stylesheet that brings its composition and fonts', function () {
    $shared = (string) file_get_contents(base_path('vite.config.ts'));
    $failures = [];

    foreach (app(ThemeRegistry::class)->all() as $slug => $theme) {
        $path = resource_path("css/themes/{$slug}.css");
        $css = is_file($path) ? (string) file_get_contents($path) : '';

        if ($css === '') {
            $failures[] = "{$slug}: no stylesheet";
        }

        $direction = $theme->layout();

        if ($direction !== VisualDirection::Default && ! str_contains($css, "@import '../compositions/{$direction->value}.css';")) {
            $failures[] = "{$slug}: does not import the {$direction->value} composition";
        }

        // The first family of a font token is the one the theme has to bring.
        foreach (['--font-sans', '--font-heading'] as $token) {
            if (preg_match("/^'([^']+)'/", $theme->tokens()['light'][$token] ?? '', $family) !== 1) {
                continue;
            }

            if (! str_contains($css, "font-family: '{$family[1]}';") && ! str_contains($shared, "bunny('{$family[1]}'")) {
                $failures[] = "{$slug}: {$family[1]} is not declared";
            }
        }

        preg_match_all("/url\('\.\.\/\.\.\/fonts\/([^']+)'\)/", $css, $files);

        foreach ($files[1] as $file) {
            if (! is_file(resource_path("fonts/{$file}"))) {
                $failures[] = "{$slug}: missing font file {$file}";
            }
        }
    }

    expect($failures)->toBe([]);
});

test('the forma theme uses the editorial composition', function () {
    expect(app(ThemeRegistry::class)->find('forma')?->layout())->toBe(VisualDirection::Editorial);
});
```

W `ThemeContrastTest.php` dodaj nad `themeCatalogue()` i użyj w trzech miejscach zamiast listy `['studio', 'ocean', 'purple', 'holiday', 'glass']`:

```php
/**
 * Datasets are built before the application boots, hence no container.
 *
 * @return list<string>
 */
function themeSlugs(): array
{
    return array_keys((new ThemeRegistry(new ThemeValidator))->all());
}
```

Import: `use App\Themes\ThemeValidator;`. Dwa użycia to `->with(themeSlugs())`, trzecie to `toEqualCanonicalizing(themeSlugs())`. Żaden test nie znika.

W `ThemeSelectionTest.php` zamień pętlę na `foreach (array_keys(app(ThemeRegistry::class)->all()) as $slug)` i dodaj import `App\Themes\ThemeRegistry`, jeśli go nie ma.

```bash
make test ARGS='--filter=ThemeAssetsTest'
```

Oczekiwane przed kodem: pierwszy test **zielony** (pięć motywów spełnia warunki), drugi **czerwony**: `null` zamiast `VisualDirection::Editorial`.

```bash
make test ARGS='--filter=ThemeContrastTest'
```

Oczekiwane: zielony, ta sama liczba testów co przed zmianą.

## Krok 2 — pliki fontów

Pliki pochodzą z Bunny Fonts, tego samego źródła, z którego korzysta build. Licencja obu krojów: SIL OFL 1.1.

```bash
mkdir -p resources/fonts/forma
```

```bash
for w in 300 400; do for s in latin latin-ext; do curl -fsS -o "resources/fonts/forma/jost-$s-$w.woff2" "https://fonts.bunny.net/jost/files/jost-$s-$w-normal.woff2"; done; done
```

```bash
for w in 400 500 600; do for s in latin latin-ext; do curl -fsS -o "resources/fonts/forma/hanken-grotesk-$s-$w.woff2" "https://fonts.bunny.net/hanken-grotesk/files/hanken-grotesk-$s-$w-normal.woff2"; done; done
```

```bash
curl -fsS -o resources/fonts/forma/OFL-Jost.txt https://raw.githubusercontent.com/google/fonts/main/ofl/jost/OFL.txt
```

```bash
curl -fsS -o resources/fonts/forma/OFL-HankenGrotesk.txt https://raw.githubusercontent.com/google/fonts/main/ofl/hankengrotesk/OFL.txt
```

```bash
file resources/fonts/forma/*
```

Oczekiwane: 10 plików „Web Open Font Format (Version 2)”, każdy ok. 6–14 KB, i 2 pliki tekstowe zaczynające się od „Copyright”. Coś innego (np. HTML) → usuń ten plik i STOP. Jeśli środowisko nie pozwala pobierać plików, STOP i poproś człowieka o ich dostarczenie.

## Krok 3 — klasa motywu

`app/Themes/FormaTheme.php`:

```php
<?php

namespace App\Themes;

use App\Enums\VisualDirection;

/** Deep lacquer green on cool plaster, light geometric headings. Fonts and decoration: resources/css/themes/forma.css. */
final class FormaTheme extends Theme
{
    public function slug(): string
    {
        return 'forma';
    }

    public function layout(): VisualDirection
    {
        return VisualDirection::Editorial;
    }

    public function tokens(): array
    {
        $fonts = [
            '--font-sans' => "'Hanken Grotesk', ui-sans-serif, system-ui, sans-serif",
            '--font-heading' => "'Jost', 'Century Gothic', ui-sans-serif, system-ui, sans-serif",
        ];

        return [
            'light' => [
                '--background' => 'oklch(0.968 0.004 150)',
                '--foreground' => 'oklch(0.23 0.012 165)',
                '--card' => 'oklch(0.99 0.002 150)',
                '--card-foreground' => 'oklch(0.23 0.012 165)',
                '--popover' => 'oklch(0.99 0.002 150)',
                '--popover-foreground' => 'oklch(0.23 0.012 165)',
                '--primary' => 'oklch(0.37 0.055 163)',
                '--primary-foreground' => 'oklch(0.985 0.004 150)',
                '--secondary' => 'oklch(0.925 0.008 150)',
                '--secondary-foreground' => 'oklch(0.28 0.014 165)',
                '--muted' => 'oklch(0.94 0.006 150)',
                '--muted-foreground' => 'oklch(0.46 0.014 165)',
                '--accent' => 'oklch(0.9 0.022 155)',
                '--accent-foreground' => 'oklch(0.3 0.045 163)',
                '--destructive' => 'oklch(0.52 0.19 27)',
                '--destructive-foreground' => 'oklch(0.99 0.003 25)',
                '--border' => 'oklch(0.87 0.008 150)',
                '--input' => 'oklch(0.61 0.012 165)',
                '--ring' => 'oklch(0.37 0.055 163)',
                '--chart-1' => 'oklch(0.37 0.055 163)',
                '--chart-2' => 'oklch(0.55 0.07 150)',
                '--chart-3' => 'oklch(0.46 0.04 200)',
                '--chart-4' => 'oklch(0.66 0.09 85)',
                '--chart-5' => 'oklch(0.58 0.11 45)',
                '--sidebar' => 'oklch(0.955 0.005 150)',
                '--sidebar-foreground' => 'oklch(0.23 0.012 165)',
                '--sidebar-primary' => 'oklch(0.37 0.055 163)',
                '--sidebar-primary-foreground' => 'oklch(0.985 0.004 150)',
                '--sidebar-accent' => 'oklch(0.9 0.022 155)',
                '--sidebar-accent-foreground' => 'oklch(0.3 0.045 163)',
                '--sidebar-border' => 'oklch(0.87 0.008 150)',
                '--sidebar-ring' => 'oklch(0.37 0.055 163)',
                '--surface-emphasis' => 'oklch(0.27 0.03 165)',
                '--surface-emphasis-foreground' => 'oklch(0.968 0.004 150)',
                ...$fonts,
            ],
            'dark' => [
                '--background' => 'oklch(0.19 0.009 165)',
                '--foreground' => 'oklch(0.93 0.006 150)',
                '--card' => 'oklch(0.23 0.011 165)',
                '--card-foreground' => 'oklch(0.93 0.006 150)',
                '--popover' => 'oklch(0.23 0.011 165)',
                '--popover-foreground' => 'oklch(0.93 0.006 150)',
                '--primary' => 'oklch(0.82 0.055 155)',
                '--primary-foreground' => 'oklch(0.2 0.02 165)',
                '--secondary' => 'oklch(0.27 0.012 165)',
                '--secondary-foreground' => 'oklch(0.9 0.008 150)',
                '--muted' => 'oklch(0.235 0.01 165)',
                '--muted-foreground' => 'oklch(0.73 0.012 160)',
                '--accent' => 'oklch(0.33 0.03 163)',
                '--accent-foreground' => 'oklch(0.92 0.03 155)',
                '--destructive' => 'oklch(0.52 0.2 27)',
                '--destructive-foreground' => 'oklch(0.99 0.003 25)',
                '--border' => 'oklch(0.33 0.014 165)',
                '--input' => 'oklch(0.55 0.014 165)',
                '--ring' => 'oklch(0.82 0.055 155)',
                '--chart-1' => 'oklch(0.82 0.055 155)',
                '--chart-2' => 'oklch(0.7 0.08 150)',
                '--chart-3' => 'oklch(0.66 0.05 200)',
                '--chart-4' => 'oklch(0.8 0.09 85)',
                '--chart-5' => 'oklch(0.72 0.11 45)',
                '--sidebar' => 'oklch(0.21 0.01 165)',
                '--sidebar-foreground' => 'oklch(0.93 0.006 150)',
                '--sidebar-primary' => 'oklch(0.82 0.055 155)',
                '--sidebar-primary-foreground' => 'oklch(0.2 0.02 165)',
                '--sidebar-accent' => 'oklch(0.33 0.03 163)',
                '--sidebar-accent-foreground' => 'oklch(0.92 0.03 155)',
                '--sidebar-border' => 'oklch(0.33 0.014 165)',
                '--sidebar-ring' => 'oklch(0.82 0.055 155)',
                '--surface-emphasis' => 'oklch(0.28 0.028 165)',
                '--surface-emphasis-foreground' => 'oklch(0.93 0.006 150)',
                ...$fonts,
            ],
        ];
    }
}
```

`--radius` celowo pominięty: narożniki wyznacza kompozycja.

## Krok 4 — arkusz motywu

`resources/css/themes/forma.css`. `@import` musi być pierwszą regułą.

```css
/*
 * Forma theme decoration.
 *
 * Token values live in App\Themes\FormaTheme. This file brings the editorial
 * composition, the fonts of the theme and one detail: a drawing scale above
 * the closing wordmark. Photos carry the rest.
 */
@import '../compositions/editorial.css';

/* Jost and Hanken Grotesk, SIL OFL 1.1 (resources/fonts/forma). */
@font-face {
    font-family: 'Jost';
    font-weight: 300;
    font-display: swap;
    src: url('../../fonts/forma/jost-latin-300.woff2') format('woff2');
    unicode-range:
        U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC,
        U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF,
        U+FFFD;
}

@font-face {
    font-family: 'Jost';
    font-weight: 300;
    font-display: swap;
    src: url('../../fonts/forma/jost-latin-ext-300.woff2') format('woff2');
    unicode-range:
        U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
        U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113;
}

@font-face {
    font-family: 'Jost';
    font-weight: 400;
    font-display: swap;
    src: url('../../fonts/forma/jost-latin-400.woff2') format('woff2');
    unicode-range:
        U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC,
        U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF,
        U+FFFD;
}

@font-face {
    font-family: 'Jost';
    font-weight: 400;
    font-display: swap;
    src: url('../../fonts/forma/jost-latin-ext-400.woff2') format('woff2');
    unicode-range:
        U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
        U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 400;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-400.woff2') format('woff2');
    unicode-range:
        U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC,
        U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF,
        U+FFFD;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 400;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-ext-400.woff2')
        format('woff2');
    unicode-range:
        U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
        U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 500;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-500.woff2') format('woff2');
    unicode-range:
        U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC,
        U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF,
        U+FFFD;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 500;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-ext-500.woff2')
        format('woff2');
    unicode-range:
        U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
        U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 600;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-600.woff2') format('woff2');
    unicode-range:
        U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC,
        U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF,
        U+FFFD;
}

@font-face {
    font-family: 'Hanken Grotesk';
    font-weight: 600;
    font-display: swap;
    src: url('../../fonts/forma/hanken-grotesk-latin-ext-600.woff2')
        format('woff2');
    unicode-range:
        U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF,
        U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113;
}

/* Button gradients move away from the text colour, never towards it. */
html[data-theme='forma']:where(:not([data-surface='admin'])) {
    --button-shade: black;
    /* Jost is drawn wider than Fraunces and needs less tightening. */
    --heading-tracking: -0.02em;
    --heading-page-leading: 1.06;
}

html.dark[data-theme='forma']:where(:not([data-surface='admin'])) {
    --button-shade: white;
}

/* Lacquer: an almost flat fill, a shade deeper at the bottom edge. */
html[data-theme='forma']:where(:not([data-surface='admin']))
    main
    [data-slot='button'][data-variant='primary'] {
    background-image: linear-gradient(
        180deg,
        var(--primary),
        color-mix(in oklab, var(--primary) 92%, var(--button-shade))
    );
}

html[data-theme='forma']:where(:not([data-surface='admin']))
    main
    [data-slot='button'][data-variant='primary']:hover {
    background-image: linear-gradient(
        180deg,
        color-mix(in oklab, var(--primary) 90%, var(--button-shade)),
        color-mix(in oklab, var(--primary) 84%, var(--button-shade))
    );
}

/* A drawing scale: a mark every 8 px, a longer one every 80 px. */
html[data-theme='forma']:where(:not([data-surface='admin']))
    [data-slot='site-footer'] {
    position: relative;
    border-top-color: transparent;
}

html[data-theme='forma']:where(:not([data-surface='admin']))
    [data-slot='site-footer']::before {
    content: '';
    position: absolute;
    inset-inline: 0;
    top: 0;
    height: 0.875rem;
    pointer-events: none;
    background-image:
        repeating-linear-gradient(
            90deg,
            var(--primary) 0 1px,
            transparent 1px 80px
        ),
        repeating-linear-gradient(
            90deg,
            color-mix(in oklab, var(--primary) 55%, transparent) 0 1px,
            transparent 1px 8px
        );
    background-repeat: no-repeat;
    background-size:
        100% 100%,
        100% 45%;
}
```

## Krok 5 — nazwy w panelu

W tablicy `'themes'` każdego pliku, po wpisie `'glass'`:

```php
        // lang/pl/admin.php
        'forma' => [
            'name' => 'Forma',
            'description' => 'Duże zdjęcia, lekkie geometryczne nagłówki i głęboka zieleń na chłodnej bieli.',
        ],
        // lang/en/admin.php
        'forma' => [
            'name' => 'Forma',
            'description' => 'Large photos, light geometric headings and a deep green on cool white.',
        ],
        // lang/de/admin.php
        'forma' => [
            'name' => 'Forma',
            'description' => 'Große Fotos, leichte geometrische Überschriften und tiefes Grün auf kühlem Weiß.',
        ],
```

Komentarzy z nazwą pliku nie wklejaj.

## Krok 6 — dokumentacja

W `docs/foundation/05-design-system-and-frontend.md`, w ADR-029, dodaj akapit:

```markdown
Fonty własne motywu: pliki WOFF2 i tekst licencji w `resources/fonts/{motyw}/`, deklaracje `@font-face` w `resources/css/themes/{motyw}.css`. Ładuje je tylko strona z tym motywem, a `vite.config.ts` i budżet krytycznego CSS zostają bez zmian. W `vite.config.ts` są wyłącznie kroje wspólne dla wielu motywów, kompozycji albo panelu. Pilnuje tego `ThemeAssetsTest`.
```

## Krok 7 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check:fix'
```

```bash
make test ARGS='--filter=Theme'
```

```bash
make test ARGS='--filter=LocalizationCatalogGateTest'
```

```bash
make npm ARGS='run build'
```

```bash
ls public/build/assets | grep -i "jost\|hanken"
```

Oczekiwane: 10 plików `woff2` z hashem w nazwie.

```bash
make npm ARGS='run check:budget'
```

Krytyczny CSS nie może się zmienić względem `develop`.

```bash
make check
```

Wygląd ocenia człowiek: panel → Ustawienia strony → Motyw → Forma → Podgląd na stronie.

Commit:

```
feat(themes): add the forma theme with its own fonts
```

## Kryteria akceptacji

- [ ] Kontrast AA w obu trybach (`ThemeContrastTest`).
- [ ] `vite.config.ts` i `bundle-budget.json` bez zmian.
- [ ] Na stronie z innym motywem przeglądarka nie pobiera plików Jost ani Hanken Grotesk.
- [ ] Focus ring przycisku głównego jest widoczny.
- [ ] Polskie znaki w nagłówkach i tekście są w kroju motywu, nie zastępczym.

## Ograniczenia tego planu

- `font-display: swap` może przesunąć tekst po załadowaniu kroju. CLS tego motywu nie jest mierzony w `perf.spec.ts`.
- Kolory wykresów i paska bocznego nie mają testu kontrastu.
- Próbka motywu w panelu pokazuje tokeny bez kompozycji, jak dla każdego motywu.

## Warunki zatrzymania

- test kontrastu jest czerwony;
- nie da się pobrać plików fontów albo plik nie jest WOFF2;
- build zgłasza błąd `@import` lub adresu fontu;
- krytyczny CSS rośnie.

## Format raportu końcowego

1. Lista zmienionych plików i SHA commita.
2. Wynik kroku 0 (każda nazwa: znaleziona albo inna i jaka).
3. Dla każdego nowego testu: rzeczywisty komunikat czerwieni przed kodem i wynik po kodzie.
4. Każda uruchomiona komenda z rzeczywistym wynikiem (liczba testów, kod wyjścia).
5. Komendy nieuruchomione i powód. Brak uruchomienia to nie PASS.
6. Odstępstwa od planu i rzeczy zauważone poza zakresem (bez naprawiania).

## Prompt dla wykonawcy

```text
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr4-theme-plan.md w repozytorium starter. Wymaga scalonego PR 2 (kompozycje w jednym miejscu).
Najważniejsze:
1. Gałąź feat/forma-theme od origin/develop; krok 0 sprawdza, czy PR 2 jest scalony.
2. Fonty trafiają do resources/fonts/forma i arkusza motywu. Nie edytuj vite.config.ts.
3. Po pobraniu sprawdź pliki poleceniem file; plik inny niż WOFF2 = stop.
4. @import kompozycji jest pierwszą regułą forma.css.
5. Wartości palety przepisz dokładnie; czerwony kontrast = stop i raport, nie poprawka na oko.
6. Testy motywów biorą listę z rejestru, ale żaden test nie znika.
7. Po Vitest nie oceniaj wyglądu bez make npm ARGS='run build'.
Jeden commit: feat(themes): add the forma theme with its own fonts
Bez pushu i PR. Na końcu raport w formacie z planu.
```
