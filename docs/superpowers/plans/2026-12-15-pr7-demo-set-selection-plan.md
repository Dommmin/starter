# PR 7 — wybór zestawu demonstracyjnego i synchroniczne obrazy

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [plan 21](../../foundation/21-industry-profiles-technical-plan.md), sekcja „Import i reset (PR 1 i 7)" i wiersz PR 7.

Kod w tym planie to wzorzec napisany na podstawie odczytu repozytorium. **Nie był uruchamiany.** Każdy krok zaczyna się od testu.

## Zgoda właściciela — potwierdzona 2026-12-15

Wiersz PR 7 w planie 21 wymaga zgody na „zmianę zachowania demo i uzgodnienie wejścia CLI do DAM". Ten plan **zawęża zakres** względem planu 21. Właściciel potwierdził wszystkie trzy punkty 15 grudnia 2026; zgoda obejmuje wyłącznie ten zakres:

1. **Bez `client.yaml` i bez importu manifestu w zestawie.** Zestaw to zwykły, typowany seeder. Powód: manifest v1 nie umie ustawić treści realizacji (PR 6) ani kolejności, a reset zawsze startuje z pustej bazy, więc wykrywanie konfliktów importu nic tu nie daje. Manifest pozostaje ścieżką projektu klienta.
2. **Bez nowego wejścia CLI do DAM.** Zestaw korzysta z obrazów generowanych przez istniejący [DemoMediaSeeder](../../../database/seeders/DemoMediaSeeder.php). Jedyna zmiana: seeder może wygenerować warianty od razu, a nie przez kolejkę. Zasady skanowania plików się nie zmieniają (seeder od dawna pomija skaner dla plików, które sam generuje). Prawdziwe zdjęcia i ich wejście do DAM to temat pierwszego briefu i decyzji D5.
3. **Zachowanie demo zmienia się tylko po ustawieniu `DEMO_SEEDER`.** Bez tej zmiennej wszystko działa jak dziś.

## Problem

- `demo:reset` zawsze sieje ten sam pokaz funkcji ([DatabaseSeeder](../../../database/seeders/DatabaseSeeder.php)). Nie da się postawić instalacji demo z innym zestawem treści.
- Nie ma podziału na dane bazowe (role, strony prawne, formularze) i przykłady.
- Obrazy demo dostają warianty dopiero, gdy kolejka wykona zadanie. Po resecie strona przez chwilę nie ma zdjęć, a jeśli kolejka nie działa — nie ma ich wcale i nikt się o tym nie dowiaduje.

## Wynik końcowy

- `config/demo.php` ma klucz `seeder` (`DEMO_SEEDER`) i zamkniętą listę `seeders` (`klucz => klasa`). W tym PR lista jest **pusta**; pierwszy zestaw dodaje PR 8.
- Z wybranym zestawem `DatabaseSeeder` sieje: role, konto demo, strony prawne, formularze kontaktowe, **seeder zestawu**, domyślne menu tam, gdzie zestaw żadnego nie dał, i brakujące sekcje strony głównej jako wyłączone. Nie sieje pokazu funkcji.
- Nieznany klucz przerywa zasiew **przed pierwszym zapisem**, a `demo:reset` odmawia **przed przebudową bazy**.
- Poza lokalnym środowiskiem i poza demo klucz jest ignorowany (z ostrzeżeniem w konsoli) — zestaw nie może trafić na stronę klienta.
- `DemoMediaSeeder` przyjmuje listę kluczy obrazów i tryb synchroniczny; w trybie synchronicznym brak wariantów kończy zasiew błędem.

## Czego NIE robić

- Żadnej migracji. Żadnych zmian w `AppServiceProvider`, middleware demo, `RebuildDemoDatabase`, harmonogramie.
- Nie dodawaj żadnego zestawu do listy `seeders` (to PR 8).
- Nie zmieniaj zachowania zasiewu bez `DEMO_SEEDER`: istniejące testy `DatabaseSeederTest`, `FeatureShowcaseSeederTest`, `DemoModeTest` mają przejść bez modyfikacji.
- Nie pozwalaj wybrać seedera ścieżką, nazwą klasy z `.env` ani parametrem żądania — tylko klucz z listy w konfiguracji.
- Nie używaj `StoreMediaAsset` ani skanera w seederze; nie zmieniaj `config/media.php`.
- Nie dotykaj lokalnego `.env`. Do `.env.example` dopisujesz jedną linię.
- Nie uruchamiaj `migrate:fresh`, `db:seed` ani `demo:reset` na lokalnej bazie.

## Zależności

PR 1 (`fix/demo-reset-exit-code`) musi być w `develop`: plan zakłada, że istnieje `app/Actions/Demo/RebuildDemoDatabase.php`, a `ResetDemoCommand::handle()` przyjmuje go jako parametr. Sprawdź:

```bash
git fetch origin
```

```bash
git show origin/develop:app/Actions/Demo/RebuildDemoDatabase.php | head -5
```

Błąd „path does not exist" → STOP, zgłoś: PR 1 nie jest scalony.

```bash
git switch -c feat/demo-set-selection origin/develop
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `config/demo.php` | + `seeder`, `seeders` |
| `.env.example` | + `DEMO_SEEDER=` |
| `database/seeders/DemoSet.php` | nowy |
| `database/seeders/DatabaseSeeder.php` | gałąź zestawu |
| `database/seeders/DemoMediaSeeder.php` | parametry `only`, `sync` |
| `app/Console/Commands/ResetDemoCommand.php` | odmowa przy nieznanym kluczu |
| `tests/Feature/DemoSetTest.php` | nowy |

---

## Krok 1 — testy (najpierw)

```bash
make artisan ARGS='make:test --pest DemoSetTest --no-interaction'
```

Zastąp treść `tests/Feature/DemoSetTest.php`:

```php
<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Demo\RebuildDemoDatabase;
use App\Enums\HomeSectionType;
use App\Models\Article;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContent;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Spatie\Permission\Models\Role;

/**
 * A demo set used only by these tests: one service, nothing else.
 */
class DemoSetTestSeeder extends Seeder
{
    public function run(): void
    {
        Service::query()->firstOrCreate(
            ['slug' => 'set-service'],
            ['name' => 'Set service', 'description' => 'From the demo set.', 'published' => true],
        );
    }
}

beforeEach(function () {
    Queue::fake();
    Notification::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
});

/**
 * Turn the demo on with the test set registered and selected.
 */
function selectDemoSet(?string $key = 'test'): void
{
    config([
        'demo.enabled' => true,
        'demo.seeders' => ['test' => DemoSetTestSeeder::class],
        'demo.seeder' => $key,
    ]);
}

test('a selected set is seeded on the base data and without the feature showcase', function () {
    selectDemoSet();

    $this->seed(DatabaseSeeder::class);

    expect(Service::query()->where('slug', 'set-service')->exists())->toBeTrue()
        ->and(User::query()->where('email', DemoContent::USER_EMAIL)->exists())->toBeTrue()
        ->and(Role::query()->count())->toBeGreaterThan(0)
        ->and(Article::query()->count())->toBe(0)
        ->and(Page::query()->whereHas('translations', fn ($query) => $query->whereIn('slug', array_merge(...array_map(array_values(...), array_values(DemoContent::PAGES)))))->count())->toBe(0)
        ->and(MediaAsset::query()->count())->toBe(0)
        // The set created no home section: every type exists, all disabled.
        ->and(HomeSection::query()->where('locale', 'en')->count())->toBe(count(HomeSectionType::cases()))
        ->and(HomeSection::query()->where('enabled', true)->count())->toBe(0);
});

test('seeding a selected set twice adds nothing', function () {
    selectDemoSet();

    $this->seed(DatabaseSeeder::class);
    $counts = [Service::query()->count(), User::query()->count(), HomeSection::query()->count(), Page::query()->count()];
    $this->seed(DatabaseSeeder::class);

    expect([Service::query()->count(), User::query()->count(), HomeSection::query()->count(), Page::query()->count()])->toBe($counts);
});

test('an unknown set stops the seeding before anything is written', function () {
    selectDemoSet('missing');

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(InvalidArgumentException::class, 'Unknown demo set [missing]');

    expect(User::query()->count())->toBe(0)->and(Role::query()->count())->toBe(0);
});

test('a selected set is ignored outside the local environment and the demo', function () {
    selectDemoSet();
    config(['demo.enabled' => false]);

    $this->seed(DatabaseSeeder::class);

    expect(Service::query()->count())->toBe(0);
});

test('demo:reset refuses an unknown set before the database is rebuilt', function () {
    selectDemoSet('missing');
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));

    $this->artisan('demo:reset')
        ->expectsOutputToContain('Unknown demo set [missing]')
        ->assertFailed();
});

test('demo images of a set get their variants at once, without the queue', function () {
    (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), ['office', 'workshop'], true);

    expect(MediaAsset::query()->count())->toBe(2)
        ->and(MediaAsset::query()->whereNull('variants')->count())->toBe(0)
        ->and(DemoMediaSeeder::assetId('office'))->not->toBeNull()
        ->and(DemoMediaSeeder::assetId('landscape'))->toBeNull();
    Queue::assertNothingPushed();

    // A second run keeps the two assets.
    (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), ['office', 'workshop'], true);
    expect(MediaAsset::query()->count())->toBe(2);
});
```

Sprawdź trzy założenia testów, zanim uruchomisz. Jeśli któreś jest fałszywe, popraw **test** i wpisz to do raportu:

- model ról to `Spatie\Permission\Models\Role` (`grep -rn "Models\\\\Role" app config | head -3`);
- środowisko testów to `testing`, więc `DemoContent::samplesEnabled()` zależy tam tylko od `demo.enabled` (`grep -n "APP_ENV" phpunit.xml`);
- `Service` ma kolumny `name`, `description`, `slug`, `published` (`grep -n "Fillable" app/Models/Service.php`).

```bash
make test ARGS='--filter=DemoSetTest'
```

Oczekiwane: wszystkie sześć CZERWONE (zestaw jest ignorowany, brak wyjątku, `run()` nie przyjmuje parametrów). Jeśli test „ignored outside…" jest zielony od razu — to w porządku, to test ochronny.

```bash
make test ARGS='--filter="DatabaseSeederTest|FeatureShowcaseSeederTest|DemoModeTest"'
```

Zapisz wynik: te testy mają być zielone teraz i po każdym kroku, bez żadnej zmiany w ich plikach.

---

## Krok 2 — konfiguracja

`config/demo.php` — dopisz po `'enabled'`:

```php

    /*
    |--------------------------------------------------------------------------
    | Demo set
    |--------------------------------------------------------------------------
    |
    | Which sample content a demo installation shows. `seeder` is a key of
    | `seeders`; empty keeps the built-in feature showcase. Only seeding and
    | `demo:reset` read it, never a request. One installation, one set.
    |
    */

    'seeder' => env('DEMO_SEEDER'),

    'seeders' => [
        // 'key' => \Database\Seeders\SomeDemoSeeder::class,
    ],
```

`.env.example` — bezpośrednio pod linią `APP_DEMO=false` dopisz `DEMO_SEEDER=`. Sprawdź, czy repo ma test porównujący `.env.example` z konfiguracją (`grep -rn "env.example" tests scripts | head`); jeśli tak, uruchom go.

---

## Krok 3 — `DemoSet`

Nowy plik `database/seeders/DemoSet.php`:

```php
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use InvalidArgumentException;

/**
 * The demo set selected for this installation (`config('demo.seeder')`): a
 * key of the closed list `config('demo.seeders')`, never a class name or a
 * path taken from the environment.
 */
final class DemoSet
{
    /**
     * Class of the selected set seeder; null when no set is selected.
     *
     * @return class-string<Seeder>|null
     *
     * @throws InvalidArgumentException When the key is not on the list.
     */
    public static function seeder(): ?string
    {
        $key = config('demo.seeder');

        if ($key === null || $key === '') {
            return null;
        }

        /** @var array<string, mixed> $seeders */
        $seeders = (array) config('demo.seeders', []);
        $class = is_string($key) ? ($seeders[$key] ?? null) : null;

        if (! is_string($class) || ! is_subclass_of($class, Seeder::class)) {
            $known = $seeders === [] ? 'none' : implode(', ', array_keys($seeders));

            throw new InvalidArgumentException(sprintf(
                'Unknown demo set [%s]. Known sets: %s.',
                is_scalar($key) ? (string) $key : gettype($key),
                $known,
            ));
        }

        return $class;
    }
}
```

---

## Krok 4 — `DatabaseSeeder`

Zmiany w `database/seeders/DatabaseSeeder.php`. Gałąź „bez zestawu" ma zostać **bajt w bajt taka sama w działaniu**.

1. Importy: `App\Actions\Home\EnsureHomeSections`.
2. Wydziel istniejący blok tworzenia konta do metody prywatnej — przenieś kod, nie zmieniaj go:

```php
    /**
     * The sample administrator of the local environment and the public demo.
     */
    private function ensureAdministrator(): void
    {
        if (User::query()->where('email', DemoContent::USER_EMAIL)->exists()) {
            return;
        }

        // No factory: the public demo runs without dev dependencies (Faker).
        $administrator = new User;
        $administrator->forceFill([
            'name' => DemoContent::USER_NAME,
            'email' => DemoContent::USER_EMAIL,
            'email_verified_at' => now(),
            'password' => Str::password(32),
        ]);
        $administrator->save();
        $administrator->assignRole(UserRole::Admin->value);
    }
```

   W `run()` w miejscu dawnego bloku zostaje `$this->ensureAdministrator();`.

3. Początek `run()`:

```php
    public function run(): void
    {
        // Resolved first: an unknown key must fail before anything is written.
        $set = DemoContent::samplesEnabled() ? DemoSet::seeder() : null;

        if (! DemoContent::samplesEnabled() && filled(config('demo.seeder'))) {
            $this->command?->warn('DEMO_SEEDER is ignored: demo sets are seeded only locally and on the public demo.');
        }

        $this->call(RolePermissionSeeder::class);

        if ($set !== null) {
            $this->seedSet($set);

            return;
        }

        // …dalej istniejący kod bez zmian…
```

4. Nowa metoda:

```php
    /**
     * A demo set instead of the feature showcase: base data, the set, then
     * the defaults for what the set left out. The set runs before the menu
     * seeder, which fills only menus that are still empty; home sections the
     * set did not create are added disabled.
     *
     * @param  class-string<Seeder>  $set
     */
    private function seedSet(string $set): void
    {
        $this->ensureAdministrator();
        $this->call(LegalPageSeeder::class);
        $this->call(ContactFormSeeder::class);
        $this->call($set);
        $this->call(NavigationMenuSeeder::class);
        app(EnsureHomeSections::class)->handle();
    }
```

5. Uzupełnij docblock `run()` o jedno zdanie: `With a demo set selected (config('demo.seeder')) the set replaces the sample content.`

Zanim zapiszesz, sprawdź, czy `LegalPageSeeder` i `ContactFormSeeder` nie zależą od przykładów sianych wcześniej w gałęzi bez zestawu (`grep -n "DemoContent\|PageSeeder\|DemoMediaSeeder" database/seeders/LegalPageSeeder.php database/seeders/ContactFormSeeder.php`). Zależność od `DemoContent::samplesEnabled()` jest w porządku; zależność od rekordów `PageSeeder` → STOP, zgłoś.

```bash
make test ARGS='--filter="DemoSetTest|DatabaseSeederTest|FeatureShowcaseSeederTest|DemoModeTest"'
```

Cztery pierwsze testy `DemoSetTest` zielone; stare pliki zielone bez zmian.

---

## Krok 5 — `demo:reset`

`app/Console/Commands/ResetDemoCommand.php` — po sprawdzeniu `demo.enabled`, **przed** `$rebuild->handle(...)`:

```php
        try {
            DemoSet::seeder();
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage().' Nothing was changed.');

            return self::FAILURE;
        }
```

Importy: `Database\Seeders\DemoSet`, `InvalidArgumentException`. Reszty komendy nie zmieniaj.

---

## Krok 6 — obrazy od razu

`database/seeders/DemoMediaSeeder.php`. Cztery zmiany, nic więcej:

1. Sygnatura i opis:

```php
    /**
     * @param  list<string>|null  $only  Keys of self::ASSETS to create; null creates all of them.
     * @param  bool  $sync  Generate the public variants now instead of queueing the job, and fail when they are missing.
     */
    public function run(RecordAuditEvent $audit, ?array $only = null, bool $sync = false): void
```

2. Pętla: `foreach (self::ASSETS as $definition) {` → `foreach (self::ASSETS as $key => $definition) {`, a filtr wstaw **bezpośrednio po** linii z `$createdAt` (nie przed nią — licznik `$remaining` ma się zmniejszać dla każdej pozycji, także pomijanej):

```php
            $createdAt = $now->copy()->subDays(3 * $remaining--);

            if ($only !== null && ! in_array($key, $only, true)) {
                continue;
            }
```

3. Istniejący zasób. Zastąp:

```php
            if (MediaAsset::query()->where('uuid', $definition['uuid'])->exists()) {
                continue;
            }
```

   przez:

```php
            $existing = MediaAsset::query()->where('uuid', $definition['uuid'])->first();
            if ($existing !== null) {
                if ($sync) {
                    $this->generateNow($existing, $key);
                }

                continue;
            }
```

4. Koniec pętli. Zastąp:

```php
            if ($status === MediaStatus::Clean && $asset->isImage()) {
                GenerateImageVariants::dispatch($asset->id);
            }
```

   przez:

```php
            if ($sync) {
                $this->generateNow($asset, $key);
            } elseif ($status === MediaStatus::Clean && $asset->isImage()) {
                GenerateImageVariants::dispatch($asset->id);
            }
```

   i dodaj metodę prywatną:

```php
    /**
     * Generate the public variants of a clean image now. A demo set must not
     * depend on a running queue worker: missing variants fail the seeding.
     */
    private function generateNow(MediaAsset $asset, string $key): void
    {
        if (! $asset->hasPassedScan() || ! $asset->isImage() || $asset->variants !== null) {
            return;
        }

        GenerateImageVariants::dispatchSync($asset->id);

        if ($asset->fresh()?->variants === null) {
            throw new RuntimeException("The variants of the demo image [{$key}] were not generated.");
        }
    }
```

   Import `RuntimeException`. Zaktualizuj jedno zdanie w docblocku klasy: po „…generated by the regular queued {@see GenerateImageVariants} job" dopisz `, or at once when a demo set asks for it (\`$sync\`)`.

Wywołanie z seedera zestawu (do użycia w PR 8, tu tylko jako informacja):

```php
$this->callWith(DemoMediaSeeder::class, ['only' => ['office', 'workshop'], 'sync' => true]);
```

```bash
make test ARGS='--filter="DemoSetTest|DatabaseSeederTest|FeatureShowcaseSeederTest|DemoModeTest"'
```

Wszystko zielone. Jeśli test obrazów jest czerwony, bo `variants` zostaje `null` na fałszywym dysku — sprawdź, jak `tests/Feature` testuje `GenerateImageVariants` (`grep -rln "GenerateImageVariants" tests | head`) i przygotuj dyski tak samo. Nie zmieniaj zadania ani generatora.

---

## Krok 7 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make check
```

Poproś człowieka o pełny `make test`.

Commit:

```
feat(demo): seed a selected demo set instead of the showcase
```

W opisie PR napisz wprost: lista zestawów jest pusta, więc PR sam niczego nie zmienia na działającym demo.

## Kryteria akceptacji

- [ ] Bez `DEMO_SEEDER` zasiew i reset działają jak przed zmianą (stare testy bez modyfikacji).
- [ ] Z wybranym zestawem nie ma artykułów, stron przykładowych ani mediów pokazu; jest konto demo, role, strony prawne, formularze.
- [ ] Dwukrotny zasiew z zestawem nie dodaje rekordów.
- [ ] Nieznany klucz: zasiew rzuca wyjątek przed pierwszym zapisem; `demo:reset` kończy się porażką bez wywołania przebudowy.
- [ ] Poza lokalnym środowiskiem i demo zestaw nie jest siany.
- [ ] Tryb synchroniczny daje warianty bez kolejki, a ich brak przerywa zasiew.
- [ ] `git diff --stat origin/develop` pokazuje wyłącznie pliki z tabeli.

## Ograniczenia tego planu

- Kod nie był uruchamiany.
- Prawdziwej przebudowy bazy (`migrate:fresh --seed` z zestawem) nie sprawdza żaden test automatyczny — tak samo jak w PR 1. Do sprawdzenia ręcznie na jednorazowej bazie instalacji demo.
- Seeder zestawu nie jest transakcyjny: błąd w połowie zostawia częściowe dane. Na demo naprawia to kolejny reset; `demo:reset` zgłasza porażkę (PR 1).
- Języki instalacji demo trzeba ustawić zgodnie z zestawem (`APP_PUBLIC_LOCALES`). Dla języka, którego zestaw nie obsługuje, powstanie domyślne menu i same wyłączone sekcje.
- `app:init-project --remove-demo` nie zna treści zestawu. Nie jest to potrzebne: projekt klienta nie wybiera zestawu.
- Izolacja instalacji demo (osobna baza, dysk, cache, kolejka) to konfiguracja wdrożenia, nie ten PR.

## Warunki zatrzymania

- PR 1 nie jest w `develop`;
- którykolwiek stary test zasiewu lub demo wymaga zmiany, żeby przejść;
- `LegalPageSeeder` lub `ContactFormSeeder` zależy od rekordów przykładowych;
- `dispatchSync` nie zapisuje wariantów mimo przygotowanych dysków;
- ten sam test jest czerwony po dwóch próbach naprawy.
