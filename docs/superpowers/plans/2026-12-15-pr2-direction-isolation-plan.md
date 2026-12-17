# PR 2 — kierunek kompozycji tylko na powierzchni publicznej

Źródło: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), uwagi F2 i F10 z [review](../../foundation/21-industry-profiles-review.md). Nie wymaga dodatkowej zgody.

Plan jest instrukcją wykonawczą. Wykonuj kroki po kolei. Nie dodawaj niczego, czego tu nie ma.

## Problem

Motyw może wybrać kompozycję (`App\Enums\VisualDirection`: `default`, `editorial`, `industrial`, `professional`). Kompozycja trafia na `<html>` jako atrybut `data-direction`.

- `resources/views/app.blade.php:7` ustawia ten atrybut także na stronach panelu (`admin/*`).
- Reguły `[data-direction='…']` w `resources/css/app.css:168,182,198` oraz klasy `[[data-direction=…]_&]` w prymitywach (`card.tsx`, `button.tsx`, `surface.tsx`) działają wtedy również w panelu.
- Dziś błąd jest uśpiony: żaden motyw nie nadpisuje `Theme::layout()`. Pierwszy motyw z kompozycją inną niż `default` zmieni wygląd panelu.

## Wynik końcowy

1. Strona panelu nigdy nie ma atrybutu `data-direction` — ani w pierwszym HTML, ani po przejściu Inertia ze strony publicznej.
2. Strona publiczna ma atrybut dla kompozycji innej niż `default`, także po powrocie z panelu.
3. Testy sprawdzają wszystkie cztery kompozycje na motywie testowym.

## Czego NIE robić

- Nie zmieniaj `resources/css/app.css` ani żadnego prymitywu w `resources/js/design-system/primitives/`.
- Nie dodawaj nowego motywu do `app/Themes/`. Motyw testowy istnieje wyłącznie w pliku testu.
- Nie zmieniaj `ThemeRegistry`, `ThemeResolver`, `Theme` ani `VisualDirection`.
- Nie zmieniaj propsów Inertia (`direction` zostaje udostępniany tak jak dziś, także w panelu).

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c fix/direction-admin-isolation origin/develop
```

Pliki untracked w katalogu roboczym (`docs/foundation/21-*.md`, `docs/superpowers/plans/2026-12-15-*.md`, `database/seeders/ArticleShowcaseSeeder.php`) nie należą do tego PR.

## Pliki

| Plik | Akcja |
| --- | --- |
| `tests/Feature/Themes/ThemeDirectionTest.php` | nowy |
| `resources/views/app.blade.php` | zmiana jednej linii + komentarz |
| `resources/js/lib/page-resolver.ts` | zmiana funkcji `syncSurface` |
| `resources/js/app.tsx` | zmiana jednego wywołania |
| `resources/js/lib/page-resolver.test.ts` | dopisanie testów |
| `resources/js/hooks/use-visual-direction.ts` | poprawka komentarza |

## Krok 1 — test Pest (najpierw, ma być czerwony)

Utwórz plik:

```bash
make artisan ARGS='make:test --pest Themes/ThemeDirectionTest --no-interaction'
```

Zastąp jego treść:

```php
<?php

use App\Enums\VisualDirection;
use App\Models\User;
use App\Themes\Theme;
use App\Themes\ThemeRegistry;
use App\Themes\ThemeValidator;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * Register one extra theme with the given composition and make it the
 * theme of the installation. No built-in theme uses a composition other
 * than the default, so the tests bring their own.
 */
function useThemeWithDirection(VisualDirection $direction): void
{
    $theme = new class($direction) extends Theme
    {
        public function __construct(private readonly VisualDirection $direction) {}

        public function slug(): string
        {
            return 'test-direction';
        }

        public function tokens(): array
        {
            return ['light' => [], 'dark' => []];
        }

        public function layout(): VisualDirection
        {
            return $this->direction;
        }
    };

    app()->instance(ThemeRegistry::class, new class(app(ThemeValidator::class), $theme) extends ThemeRegistry
    {
        public function __construct(ThemeValidator $validator, private readonly Theme $extra)
        {
            parent::__construct($validator);
        }

        public function all(): array
        {
            return [...parent::all(), $this->extra->slug() => $this->extra];
        }
    });

    config(['app.theme' => 'test-direction']);
}

test('a public page carries the composition of its theme', function (VisualDirection $direction) {
    useThemeWithDirection($direction);

    $response = $this->get('/');

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('direction', $direction->value));
    expect($response->getContent())
        ->toContain('data-theme="test-direction"')
        ->toContain('data-direction="'.$direction->value.'"');
})->with([
    'editorial' => [VisualDirection::Editorial],
    'industrial' => [VisualDirection::Industrial],
    'professional' => [VisualDirection::Professional],
]);

test('the default composition renders no attribute', function () {
    useThemeWithDirection(VisualDirection::Default);

    expect($this->get('/')->getContent())
        ->toContain('data-theme="test-direction"')
        ->not->toContain('data-direction=');
});

test('the admin panel never carries the composition of the public theme', function (VisualDirection $direction) {
    useThemeWithDirection($direction);

    $html = $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.index'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-surface="admin"')
        ->not->toContain('data-direction=');
})->with([
    'editorial' => [VisualDirection::Editorial],
    'industrial' => [VisualDirection::Industrial],
    'professional' => [VisualDirection::Professional],
]);
```

Uruchom:

```bash
make test ARGS='--filter=ThemeDirectionTest'
```

Oczekiwany stan przed poprawką:

- testy „a public page carries…" i „the default composition…" — **zielone** (to zachowanie już działa),
- test „the admin panel never carries…" — **czerwony** w trzech wariantach (HTML panelu zawiera `data-direction=`).

Jeśli testy publiczne są czerwone, problem jest w helperze `useThemeWithDirection`, nie w aplikacji. **Nie zmieniaj wtedy kodu aplikacji.** Zatrzymaj się i zgłoś pełny komunikat błędu.

## Krok 2 — Blade

W `resources/views/app.blade.php` zmień dwie rzeczy.

Komentarz w linii 4 — zastąp:

```blade
{{-- Theme of the request (App\Themes); its tokens never reach the admin surface. Its composition is data-direction, the default needs no attribute. --}}
```

na:

```blade
{{-- Theme of the request (App\Themes); neither its tokens nor its composition reach the admin surface. The composition is data-direction, the default needs no attribute; keep in sync with syncSurface() in resources/js/lib/page-resolver.ts --}}
```

W tagu `<html …>` (linia 7) zastąp dokładnie ten fragment:

```blade
@if($direction !== \App\Enums\VisualDirection::Default) data-direction="{{ $direction->value }}" @endif
```

na:

```blade
@if($surface === null && $direction !== \App\Enums\VisualDirection::Default) data-direction="{{ $direction->value }}" @endif
```

Reszta tagu `<html>` bez zmian. Zmienna `$surface` jest już zdefiniowana w linii 3.

Uruchom ponownie:

```bash
make test ARGS='--filter=ThemeDirectionTest'
```

Oczekiwane: wszystkie zielone.

## Krok 3 — testy Vitest (najpierw, mają być czerwone)

W `resources/js/lib/page-resolver.test.ts` zmień import:

```ts
import { surfaceFor, syncSurface } from './page-resolver';
```

i dopisz na końcu pliku:

```ts
describe('syncSurface', () => {
    const root = document.documentElement;

    it('keeps the composition of the theme on public pages', () => {
        syncSurface('welcome', 'editorial');

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('editorial');
    });

    it('removes the composition when entering the admin panel', () => {
        syncSurface('welcome', 'industrial');
        syncSurface('admin/index', 'industrial');

        expect(root.dataset.surface).toBe('admin');
        expect(root.dataset.direction).toBeUndefined();
    });

    it('restores the composition when leaving the admin panel', () => {
        syncSurface('admin/index', 'professional');
        syncSurface('welcome', 'professional');

        expect(root.dataset.surface).toBeUndefined();
        expect(root.dataset.direction).toBe('professional');
    });

    it('renders no attribute for the default composition', () => {
        syncSurface('welcome', 'editorial');
        syncSurface('welcome', 'default');

        expect(root.dataset.direction).toBeUndefined();
    });

    it('renders no attribute when the page shares no composition', () => {
        syncSurface('welcome', 'editorial');
        syncSurface('welcome');

        expect(root.dataset.direction).toBeUndefined();
    });
});
```

## Krok 4 — `syncSurface`

W `resources/js/lib/page-resolver.ts` zastąp całą funkcję `syncSurface`:

```ts
/**
 * Keeps <html> in step with the page across Inertia visits: the surface and,
 * on public pages only, the composition of the theme (`data-direction`).
 * app.blade.php renders the same decision for the first response.
 */
export function syncSurface(name: string, direction?: string): void {
    const surface = surfaceFor(name);
    const root = document.documentElement;

    if (surface) {
        root.dataset.surface = surface;
    } else {
        delete root.dataset.surface;
    }

    if (surface === null && direction !== undefined && direction !== 'default') {
        root.dataset.direction = direction;
    } else {
        delete root.dataset.direction;
    }
}
```

W `resources/js/app.tsx` zastąp wywołanie w `router.on('navigate', …)`:

```ts
router.on('navigate', (event) => {
    syncSurface(
        event.detail.page.component,
        event.detail.page.props.direction,
    );
});
```

Jeśli TypeScript zgłosi, że `direction` nie istnieje na typie propsów, użyj:

```ts
        event.detail.page.props.direction as string | undefined,
```

Nie zmieniaj plików typów.

## Krok 5 — komentarz hooka

W `resources/js/hooks/use-visual-direction.ts` zastąp w komentarzu fragment:

```text
 * Visual direction of the installation (`APP_DIRECTION`), for choosing a
```

na:

```text
 * Composition of the active theme (`Theme::layout()`), for choosing a
```

Kod hooka bez zmian.

## Krok 6 — weryfikacja

```bash
make test ARGS='--filter=Theme'
```

```bash
make npm ARGS='run types:check'
```

```bash
make npm ARGS='run check'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make npm ARGS='run check:ui-contract'
```

```bash
make test
```

Uwaga: `npm run check` uruchamia Vitest, który kasuje manifest fontów działającego serwera Vite. Po tej komendzie wygląd strony w przeglądarce jest niewiarygodny do restartu Vite — nie oceniaj wyglądu i nie rób zrzutów.

## Krok 7 — commit

```bash
git status --short
```

```bash
git diff
```

```bash
git add tests/Feature/Themes/ThemeDirectionTest.php resources/views/app.blade.php resources/js/lib/page-resolver.ts resources/js/lib/page-resolver.test.ts resources/js/app.tsx resources/js/hooks/use-visual-direction.ts
```

```bash
git diff --cached --stat
```

Komunikat (bez `--no-verify`):

```text
fix(themes): keep the composition off the admin surface
```

Nie pushuj. Nie otwieraj PR.

## Kryteria akceptacji

- [ ] Pierwszy HTML strony publicznej ma `data-direction` dla trzech kompozycji i nie ma go dla `default`.
- [ ] Pierwszy HTML panelu nie ma `data-direction` dla żadnej kompozycji.
- [ ] `syncSurface` zdejmuje atrybut przy wejściu do panelu i przywraca przy wyjściu.
- [ ] Diff obejmuje dokładnie sześć plików; brak zmian w CSS, prymitywach i `app/Themes/`.

## Ograniczenia (wpisz do raportu)

- Nie sprawdzono wyglądu w przeglądarce (hipoteza H2 z planu 21 pozostaje do weryfikacji przez człowieka).
- Testy Pest nie wykonują Reacta: gałęzie `direction === '…'` w ekranach publicznych nie są tu renderowane. Pokryje je PR 8 (E2E).
- ADR-029 w dokumencie 05 nie jest aktualizowany w tym PR.

## Kiedy się zatrzymać i zapytać

- Testy publiczne z kroku 1 są czerwone przed jakąkolwiek zmianą aplikacji.
- Do przejścia testów trzeba zmienić plik spoza tabeli.
- `ui-contract` zgłasza naruszenie.
- Dwie nieudane próby naprawy tego samego błędu.
