# PR 1 — reset demo zwraca prawdziwy wynik

Źródło: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), uwaga F1 z [review](../../foundation/21-industry-profiles-review.md). Decyzja D3 zaakceptowana przez właściciela 2026-12-15.

Plan jest instrukcją wykonawczą. Wykonuj kroki po kolei. Nie dodawaj niczego, czego tu nie ma.

## Problem

`demo:reset` wypisuje „The demo was reset." i zwraca sukces, nawet gdy baza nie została przebudowana:

- `app/Console/Commands/ResetDemoCommand.php:24-27` ignoruje kod wyjścia `migrate:fresh`.
- `app/Providers/AppServiceProvider.php:190` zakazuje komend destrukcyjnych przy `APP_ENV=production`. Wtedy `migrate:fresh` zwraca kod 1 bez wyjątku.
- Po resecie nikt nie czyści cache (`DatabaseSeeder` ma `WithoutModelEvents`, więc zdarzenia modeli nie czyszczą cache stron).

## Wynik końcowy

1. Komenda zwraca błąd, gdy przebudowa się nie powiodła.
2. Na instalacji demo zakaz komend destrukcyjnych jest zdejmowany **tylko na czas tego jednego wywołania** i przywracany w `finally`. Ręczne `migrate:fresh` na demo pozostaje zakazane.
3. Po udanej przebudowie komenda sprawdza, że konto demo istnieje, i czyści cache.

## Gałąź

```bash
git fetch origin
```

```bash
git switch -c fix/demo-reset-exit-code origin/develop
```

Pliki untracked w katalogu roboczym (`docs/foundation/21-*.md`, `docs/superpowers/plans/2026-12-15-*.md`, `database/seeders/ArticleShowcaseSeeder.php`) nie należą do tego PR. Nie dodawaj ich do commita.

## Pliki

| Plik | Akcja |
| --- | --- |
| `app/Actions/Demo/RebuildDemoDatabase.php` | nowy |
| `app/Console/Commands/ResetDemoCommand.php` | zmiana |
| `tests/Feature/DemoModeTest.php` | zmiana (dopisanie testów) |

Żadnych innych plików. `AppServiceProvider.php` zostaje bez zmian.

## Krok 1 — testy (najpierw, mają być czerwone)

W `tests/Feature/DemoModeTest.php` dodaj importy na górze pliku (zachowaj kolejność alfabetyczną istniejących):

```php
use App\Actions\Demo\RebuildDemoDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
```

**Zmień** istniejący test `demo:reset refuses to run outside the demo and changes nothing` — dodaj na jego początku jedną linię, reszta bez zmian:

```php
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));
```

**Dopisz** na końcu pliku:

```php
test('demo:reset reports success only after the database was rebuilt', function () {
    config(['demo.enabled' => true]);
    User::factory()->create(['email' => DemoContent::USER_EMAIL]);
    Cache::put('demo-reset-probe', 1);
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->once()->andReturn(0));

    $this->artisan('demo:reset')
        ->expectsOutputToContain('The demo was reset.')
        ->assertSuccessful();

    expect(Cache::has('demo-reset-probe'))->toBeFalse();
});

test('demo:reset fails when the rebuild fails and keeps the cache', function () {
    config(['demo.enabled' => true]);
    User::factory()->create(['email' => DemoContent::USER_EMAIL]);
    Cache::put('demo-reset-probe', 1);
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->once()->andReturn(1));

    $this->artisan('demo:reset')
        ->expectsOutputToContain('The demo database was not rebuilt')
        ->doesntExpectOutputToContain('The demo was reset.')
        ->assertFailed();

    expect(Cache::has('demo-reset-probe'))->toBeTrue();
});

test('demo:reset fails when the rebuilt database has no demo administrator', function () {
    config(['demo.enabled' => true]);
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldReceive('handle')->once()->andReturn(0));

    $this->artisan('demo:reset')
        ->expectsOutputToContain('demo administrator is missing')
        ->doesntExpectOutputToContain('The demo was reset.')
        ->assertFailed();
});

test('the rebuild refuses to run outside the demo', function () {
    $faq = Faq::factory()->create();

    expect(fn () => app(RebuildDemoDatabase::class)->handle())->toThrow(LogicException::class);

    expect(Faq::query()->whereKey($faq->id)->exists())->toBeTrue();
});
```

Uruchom:

```bash
make test ARGS='--filter=DemoModeTest'
```

Oczekiwane: nowe testy czerwone, bo klasa `RebuildDemoDatabase` nie istnieje. Jeśli czerwone są z innego powodu, zatrzymaj się i zgłoś.

### Zakaz bezwzględny

**Nie pisz testu, który wywołuje prawdziwe `RebuildDemoDatabase::handle()` przy `demo.enabled = true`.** Taki test przebuduje bazę testową. Nie uruchamiaj też `demo:reset` ani `migrate:fresh` ręcznie. Szczęśliwa ścieżka samej akcji pozostaje świadomie bez testu automatycznego (patrz „Ograniczenia").

## Krok 2 — akcja

Utwórz `app/Actions/Demo/RebuildDemoDatabase.php` dokładnie o tej treści:

```php
<?php

namespace App\Actions\Demo;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rebuilds the database of the public demo (`migrate:fresh --seed`) and
 * returns the exit code of that command.
 *
 * Production forbids destructive commands (AppServiceProvider). The demo is
 * the one accepted exception (owner decision D3, 2026-12-15): the ban is
 * lifted for this single call and restored afterwards, so a manual
 * `migrate:fresh` stays forbidden on the demo too.
 *
 * Not final: the command tests replace it with a mock.
 */
class RebuildDemoDatabase
{
    public function handle(?OutputInterface $output = null): int
    {
        if (! config('demo.enabled')) {
            throw new LogicException('The demo database is rebuilt only on the public demo (APP_DEMO=true).');
        }

        DB::prohibitDestructiveCommands(false);

        try {
            return Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true], $output);
        } finally {
            DB::prohibitDestructiveCommands(app()->isProduction());
        }
    }
}
```

Uwagi, których nie wolno zmienić:

- Klasa **nie może** być `final` — Mockery nie zamockuje klasy finalnej.
- Nie łap wyjątków z `Artisan::call`. Wyjątek z seedera ma przerwać komendę.
- Warunek `config('demo.enabled')` musi być pierwszą instrukcją metody.

## Krok 3 — komenda

Zastąp w `app/Console/Commands/ResetDemoCommand.php` importy i metodę `handle()`. Atrybuty `#[Signature]` i `#[Description]` zostają bez zmian.

Importy (pełna lista po zmianie):

```php
use App\Actions\Demo\RebuildDemoDatabase;
use App\Models\User;
use Database\Seeders\DemoContent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
```

Metoda:

```php
    /**
     * Execute the console command.
     */
    public function handle(RebuildDemoDatabase $rebuild): int
    {
        if (! config('demo.enabled')) {
            $this->error('demo:reset runs only on the public demo (APP_DEMO=true). Nothing was changed.');

            return self::FAILURE;
        }

        $exitCode = $rebuild->handle($this->output);

        if ($exitCode !== self::SUCCESS) {
            $this->error("The demo database was not rebuilt (migrate:fresh exited with code {$exitCode}).");

            return self::FAILURE;
        }

        if (! User::query()->where('email', DemoContent::USER_EMAIL)->exists()) {
            $this->error('The demo was rebuilt, but the demo administrator is missing; the one-click sign-in will not work.');

            return self::FAILURE;
        }

        // Seeders run without model events, so nothing emptied the caches.
        $this->callSilent('cache:clear');
        $this->callSilent('responsecache:clear');

        $this->info('The demo was reset.');

        return self::SUCCESS;
    }
```

Komunikat odmowy (`demo:reset runs only on the public demo…`) musi zostać znak w znak — sprawdza go istniejący test.

## Krok 4 — weryfikacja

Uruchamiaj po kolei. Każda komenda musi przejść, zanim przejdziesz dalej.

```bash
make test ARGS='--filter=DemoModeTest'
```

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make composer ARGS='types:check'
```

```bash
make test
```

Jeśli `responsecache:clear` zgłosi w teście błąd nieznanej komendy lub magazynu, **nie usuwaj** tej linii i nie zmieniaj konfiguracji. Zatrzymaj się i zgłoś dokładny komunikat.

## Krok 5 — commit

```bash
git status --short
```

```bash
git diff
```

Dodaj tylko trzy pliki z tabeli:

```bash
git add app/Actions/Demo/RebuildDemoDatabase.php app/Console/Commands/ResetDemoCommand.php tests/Feature/DemoModeTest.php
```

```bash
git diff --cached --stat
```

Komunikat (bez `--no-verify`):

```text
fix(demo): fail demo:reset when the rebuild fails
```

Nie pushuj. Nie otwieraj PR. Push wykonuje człowiek.

## Kryteria akceptacji

- [ ] `demo:reset` poza demo: odmowa, akcja niewywołana, dane nietknięte.
- [ ] Kod wyjścia przebudowy ≠ 0: komenda kończy się błędem, bez „The demo was reset.", cache nietknięty.
- [ ] Brak konta demo po przebudowie: błąd.
- [ ] Sukces: komunikat, kod 0, cache wyczyszczony.
- [ ] Akcja wywołana poza demo rzuca `LogicException` i nie rusza bazy.
- [ ] `AppServiceProvider.php` bez zmian; diff obejmuje dokładnie trzy pliki.

## Ograniczenia (wpisz do raportu)

- Prawdziwe wykonanie `migrate:fresh --seed` przez akcję oraz zdjęcie i przywrócenie zakazu nie są pokryte testem automatycznym — test przebudowałby bazę testową. Do sprawdzenia ręcznie przez człowieka na instalacji demo.
- Sesje w Redis nie są czyszczone; po resecie zalogowany administrator demo zostanie wylogowany przy następnym żądaniu.
- Dokument `docs/foundation/10-…` nie jest aktualizowany w tym PR.

## Kiedy się zatrzymać i zapytać

- Test jest czerwony z powodu innego niż opisany.
- Do przejścia testów trzeba zmienić plik spoza tabeli.
- PHPStan lub Pint wymaga zmiany sygnatury z planu.
- Dwie nieudane próby naprawy tego samego błędu.
