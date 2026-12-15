# FORMA PR 3 — wspólna baza zestawów demo

Plan wykonawczy dla agenta wdrażającego. Źródło zakresu: [22 — dema branżowe](../../foundation/22-industry-demos.md), sekcja „Zestaw demo”. Kod powstał na podstawie odczytu repozytorium i nie był uruchamiany.

## Problem

`NeutralDemoSeeder` zawiera prywatne metody do tworzenia usług, realizacji i menu. Drugi zestaw musiałby je skopiować. Poza tym:

- `DemoMediaSeeder` umie tylko generować plansze; nie ma jak podać prawdziwego zdjęcia,
- język angielski jest wpisany na stałe jako język rekordu, więc instalacja z polskim językiem domyślnym pokazałaby angielskie treści pod polskim adresem,
- test zestawu sprawdza nazwy jednego zestawu, więc każdy kolejny wymagałby kopii pliku.

## Wynik końcowy

- `Database\Seeders\Demo\DemoSetSeeder`: klasa bazowa zestawów. Używa jej `NeutralDemoSeeder`, a od PR 5 także FORMA.
- `Database\Seeders\Demo\RichText`: budowanie dokumentów rich text.
- Zdjęcie zestawu bierze się z pliku `{demo.images_path}/{zestaw}/{plik}`, a gdy go nie ma, powstaje plansza. Podmiana zdjęć nie wymaga zmiany kodu.
- Językiem rekordu jest domyślny język instalacji (`APP_PUBLIC_DEFAULT`), jeśli zestaw ma w nim treść.
- `tests/Feature/DemoSetsTest.php` sprawdza **każdy** zestaw z `config/demo.php`: warianty obrazów, brak martwych linków i powtórny zasiew. Nowy zestaw nie potrzebuje nowego pliku testu.

## Czego NIE robić

- Nie zmieniaj danych zestawu `neutral` widocznych w `NeutralDemoSeederTest` i `demo-set.spec.ts`. Nie edytuj tych testów.
- Nie zmieniaj stałej `DemoMediaSeeder::ASSETS` ani znaczenia istniejących parametrów `$only` i `$sync`. Korzysta z nich także cudzy, nieśledzony seeder.
- Nie dodawaj plików graficznych do repozytorium.
- Nie twórz rejestru branż, interfejsów ani modeli. To tylko seedery.
- Nie używaj fabryk ani Fakera.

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

Brak (niezależny od PR 1 i PR 2).

```bash
git fetch origin
```

```bash
git switch -c refactor/demo-set-foundation origin/develop
```

## Krok 0 — potwierdź nazwy

Brak wyniku → STOP i zgłoś.

```bash
grep -n "public function run(RecordAuditEvent \$audit, ?array \$only = null, bool \$sync = false)" database/seeders/DemoMediaSeeder.php
```

```bash
grep -n "private function menu(\|private function service(\|private function project(\|private function body(" database/seeders/NeutralDemoSeeder.php
```

Oczekiwane: 4 wyniki.

```bash
grep -rn "NeutralDemoSeeder" app config tests --include=*.php
```

Oczekiwane: `PrepareE2eCommand.php` (używa `catalog()`, `LOCALES`, `portfolio()`) i `config/demo.php`.

```bash
grep -n "function getPublicDefault" app/Services/Localization/LocalizationConfig.php
```

```bash
grep -n "Database..Seeders" composer.json
```

## Pliki

| Plik | Zmiana |
| --- | --- |
| `database/seeders/Demo/DemoSetSeeder.php` | nowy: klasa bazowa |
| `database/seeders/Demo/RichText.php` | nowy: dokumenty rich text |
| `database/seeders/DemoMediaSeeder.php` | dwa opcjonalne parametry i odczyt pliku |
| `database/seeders/NeutralDemoSeeder.php` | dziedziczy po bazie |
| `config/demo.php` | + `images_path` |
| `.gitignore` | + zdjęcia zestawów |
| `tests/Feature/DemoSetsTest.php` | nowy: test każdego zestawu |

---

## Krok 1 — test (najpierw)

```bash
make artisan ARGS='make:test --pest DemoSetsTest --no-interaction'
```

Treść `tests/Feature/DemoSetsTest.php`:

```php
<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Project;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoMediaSeeder;
use Database\Seeders\NeutralDemoSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Contract of every demo set registered in config/demo.php. A new set is
 * covered by its entry there; it needs no test file of its own.
 */
beforeEach(function () {
    // Not Queue::fake(): it also swallows dispatchSync, so no variants would be made.
    config(['queue.default' => 'null']);
    Notification::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    // Placeholders only, also on a machine that has the real photos.
    config(['demo.images_path' => storage_path('framework/testing/no-demo-images')]);
});

/**
 * Keys of the registered sets. Datasets are built before the application
 * boots, so the file is read directly.
 *
 * @return list<string>
 */
function demoSetKeys(): array
{
    return array_keys((require dirname(__DIR__, 2).'/config/demo.php')['seeders']);
}

function seedDemoSet(string $set): void
{
    config(['demo.enabled' => true, 'demo.seeder' => $set]);
    test()->seed(DatabaseSeeder::class);
}

/**
 * Internal links in the props of a page: menus, lists, actions and the links
 * of rich text.
 *
 * @param  array<array-key, mixed>  $props
 * @return list<string>
 */
function demoSetLinks(array $props): array
{
    $links = [];

    array_walk_recursive($props, function (mixed $value, int|string $key) use (&$links): void {
        if (! is_string($value)) {
            return;
        }

        $targets = match (true) {
            $key === 'bodyHtml' => preg_match_all('/href="([^"]+)"/', $value, $found) ? $found[1] : [],
            in_array($key, ['url', 'href', 'listUrl', 'contactUrl'], true) => [$value],
            default => [],
        };

        foreach ($targets as $target) {
            $address = url(explode('#', $target)[0]);

            if ($address === url('/') || str_starts_with($address, url('/').'/')) {
                $links[] = $address;
            }
        }
    });

    return $links;
}

test('every page of a demo set opens and no internal link is dead', function (string $set) {
    seedDemoSet($set);

    expect(MediaAsset::query()->whereNull('variants')->count())->toBe(0);

    $queue = [url('/'), url('/pl'), url('/services'), url('/projects'), url('/pl/services'), url('/pl/projects')];
    $seen = [];
    $failures = [];

    while ($queue !== []) {
        $address = array_shift($queue);

        if (isset($seen[$address])) {
            continue;
        }

        $seen[$address] = true;
        $response = $this->get($address);

        if ($response->getStatusCode() !== 200) {
            $failures[] = "{$address}: {$response->getStatusCode()}";

            continue;
        }

        $page = json_decode((string) json_encode($response->viewData('page')), true);
        $queue = [...$queue, ...demoSetLinks($page['props'])];
    }

    expect($failures)->toBe([])
        // Home, two lists, at least one service and one project in both languages.
        ->and(count($seen))->toBeGreaterThanOrEqual(10);
})->with(demoSetKeys());

test('seeding a demo set again adds nothing', function (string $set) {
    $counts = fn (): array => [
        Service::query()->count(),
        Project::query()->count(),
        Page::query()->count(),
        MediaAsset::query()->count(),
        MenuItem::query()->count(),
    ];

    seedDemoSet($set);
    $before = $counts();
    seedDemoSet($set);

    expect($counts())->toBe($before);
})->with(demoSetKeys());

test('records hold the default language of the installation', function () {
    config(['localization.public_default' => 'pl']);
    app()->forgetInstance(LocalizationConfig::class);

    (new NeutralDemoSeeder)->catalog();

    $service = Service::query()->where('slug', 'doradztwo')->sole();

    expect($service->name)->toBe('Doradztwo')
        ->and($service->translations()->pluck('slug', 'locale')->all())->toBe(['en' => 'consulting'])
        // A project without a version in the default language cannot be a record.
        ->and(Project::query()->where('slug', 'workshop-series')->exists())->toBeFalse();
});

test('a delivered photo replaces the placeholder and a wrong file stops the seeding', function () {
    $directory = storage_path('framework/testing/demo-images-'.uniqid());
    File::ensureDirectoryExists($directory);
    $definition = ['uuid' => 'de000000-0000-4000-a000-0000000000ff', 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'width' => 300, 'height' => 200, 'color' => '334155', 'alt' => 'A room', 'status' => \App\Enums\MediaStatus::Clean];
    $seed = fn () => (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), sync: true, definitions: ['photo' => $definition], directory: $directory);

    try {
        $image = imagecreatetruecolor(640, 480);
        imagejpeg($image, $directory.'/photo.jpg');
        $seed();

        $asset = MediaAsset::query()->where('uuid', $definition['uuid'])->sole();
        expect([$asset->width, $asset->height])->toBe([640, 480]);

        $asset->delete();
        File::put($directory.'/photo.jpg', 'not an image');
        expect($seed)->toThrow(RuntimeException::class, 'photo.jpg');
    } finally {
        File::deleteDirectory($directory);
    }
});
```

Przenieś `\App\Enums\MediaStatus` do importów, jeśli zrobi to Pint.

```bash
make test ARGS='--filter=DemoSetsTest'
```

Oczekiwany wynik przed kodem, dla każdego testu osobno:

| Test | Oczekiwany wynik |
| --- | --- |
| `every page of a demo set opens…` | zielony (opisuje stan obecny; chroni refaktoryzację) |
| `seeding a demo set again…` | zielony z tego samego powodu |
| `records hold the default language…` | czerwony: brak usługi ze slugiem `doradztwo` (`ModelNotFoundException`) |
| `a delivered photo…` | czerwony: nieznany parametr nazwany `$definitions` |

Jeśli pierwszy test jest czerwony na starym kodzie, to znaleziony martwy link. STOP i zgłoś adres.

## Krok 2 — `RichText`

`database/seeders/Demo/RichText.php`:

```php
<?php

namespace Database\Seeders\Demo;

/**
 * Nodes of the editor's rich text JSON used by the demo sets.
 */
final class RichText
{
    /**
     * @param  array<string, mixed>|null  ...$nodes  A null (e.g. a missing image) is left out.
     * @return array<string, mixed>
     */
    public static function doc(?array ...$nodes): array
    {
        return ['type' => 'doc', 'content' => array_values(array_filter($nodes, fn (?array $node): bool => $node !== null))];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function heading(string $text, int $level = 2): array
    {
        return ['type' => 'heading', 'attrs' => ['level' => $level], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * Two columns: the name of a parameter and its value.
     *
     * @param  array<string, string>  $rows
     * @return array<string, mixed>
     */
    public static function parameters(array $rows): array
    {
        $content = [];
        foreach ($rows as $name => $value) {
            $content[] = ['type' => 'tableRow', 'content' => [
                ['type' => 'tableHeader', 'content' => [self::paragraph($name)]],
                ['type' => 'tableCell', 'content' => [self::paragraph($value)]],
            ]];
        }

        return ['type' => 'table', 'content' => $content];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function image(?int $mediaId, string $alt, ?string $caption = null): ?array
    {
        return $mediaId === null ? null : ['type' => 'image', 'attrs' => [
            'mediaId' => $mediaId,
            'alt' => $alt,
            ...($caption === null ? [] : ['caption' => $caption]),
        ]];
    }
}
```

## Krok 3 — `DemoMediaSeeder`

1. Sygnatura i początek `run()`:

```php
    /**
     * @param  list<string>|null  $only  Keys of the definitions to create; null creates all of them.
     * @param  bool  $sync  Generate the public variants now instead of queueing the job, and fail when they are missing.
     * @param  array<string, array{uuid: string, name: string, mime: string, width?: int, height?: int, color?: string, alt: string|null, status: MediaStatus}>|null  $definitions  Images of a demo set; null = self::ASSETS.
     * @param  string|null  $directory  Where the photos of the set are delivered; a file that is not there becomes a generated placeholder.
     */
    public function run(RecordAuditEvent $audit, ?array $only = null, bool $sync = false, ?array $definitions = null, ?string $directory = null): void
    {
        $definitions ??= self::ASSETS;
        $owner = User::query()->where('email', DemoContent::USER_EMAIL)->first();
        $disk = (string) config('media.disk');
        $now = now();
        $remaining = count($definitions);

        foreach ($definitions as $key => $definition) {
```

2. W pętli zamień `$bytes = $this->fileContents($definition);` na:

```php
            $photo = $this->deliveredPhoto($directory, $definition);
            $bytes = $photo ?? $this->fileContents($definition);
```

3. W `forceFill` nie zmieniaj `width` i `height`: zadanie wariantów zapisuje rzeczywisty rozmiar.

4. Po metodzie `run()` dodaj:

```php
    /**
     * Bytes of a photo delivered for a demo set; null when there is no file.
     * A file of the wrong type or too heavy for the web stops the seeding.
     *
     * @param  array{uuid: string, name: string, mime: string, width?: int, height?: int, color?: string, alt: string|null, status: MediaStatus}  $definition
     */
    private function deliveredPhoto(?string $directory, array $definition): ?string
    {
        $path = $directory === null ? null : "{$directory}/{$definition['name']}";

        if ($path === null || ! is_file($path)) {
            return null;
        }

        $bytes = (string) file_get_contents($path);
        $info = getimagesizefromstring($bytes);

        if ($info === false || $info['mime'] !== $definition['mime']) {
            throw new RuntimeException("The demo photo [{$path}] is not a {$definition['mime']} file.");
        }

        if (strlen($bytes) > self::MAX_PHOTO_BYTES) {
            throw new RuntimeException("The demo photo [{$path}] is larger than 1.5 MB; export it again.");
        }

        return $bytes;
    }
```

5. Nad `ASSETS` dodaj:

```php
    /** Upper limit of a delivered photo; the recommended weight is in docs 23. */
    private const int MAX_PHOTO_BYTES = 1_572_864;
```

## Krok 4 — `DemoSetSeeder`

`database/seeders/Demo/DemoSetSeeder.php`:

```php
<?php

namespace Database\Seeders\Demo;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\HomeSectionType;
use App\Enums\MediaStatus;
use App\Enums\MenuLocation;
use App\Enums\PublicationStatus;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Services\Localization\LocalizationConfig;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Database\Seeder;
use LogicException;
use Spatie\LaravelData\Data;

/**
 * Base of the demo sets (config('demo.seeders')): how a set writes services,
 * projects, pages, home sections, menus and images. A set adds only its
 * content. Every method is idempotent: an existing record is kept as edited.
 *
 * Content is given per language. The version in the default language of the
 * installation becomes the record, the others its translations, so one set
 * serves an English-first and a Polish-first installation.
 */
abstract class DemoSetSeeder extends Seeder
{
    /**
     * Languages the set has content in.
     *
     * @return non-empty-list<string>
     */
    abstract protected function locales(): array;

    /**
     * Images of the set: file name and size of the placeholder, alt text per
     * language. The photo is `{demo.images_path}/{set}/{file}`.
     *
     * @return array<string, array{uuid: string, file: string, width: int, height: int, color: string, alt: array<string, string>}>
     */
    protected function images(): array
    {
        return [];
    }

    /** Language stored in the record itself. */
    protected function recordLocale(): string
    {
        $default = app(LocalizationConfig::class)->getPublicDefault();

        return in_array($default, $this->locales(), true) ? $default : $this->locales()[0];
    }

    /** Create the images of the set with their variants at once. */
    protected function seedImages(string $set): void
    {
        $definitions = [];
        foreach ($this->images() as $key => $image) {
            $definitions[$key] = [
                'uuid' => $image['uuid'],
                'name' => $image['file'],
                'mime' => 'image/jpeg',
                'width' => $image['width'],
                'height' => $image['height'],
                'color' => $image['color'],
                // One alt per asset: the language of the record. Rich text carries its own.
                'alt' => $image['alt'][$this->recordLocale()],
                'status' => MediaStatus::Clean,
            ];
        }

        (new DemoMediaSeeder)->run(
            app(RecordAuditEvent::class),
            sync: true,
            definitions: $definitions,
            directory: config('demo.images_path').'/'.$set,
        );
    }

    protected function imageId(string $key): ?int
    {
        $id = MediaAsset::query()->where('uuid', $this->images()[$key]['uuid'])->value('id');

        return is_int($id) ? $id : null;
    }

    /**
     * @param  array<string, array<string, string>>  $versions  Field values by language, `slug` included.
     */
    protected function service(int $position, array $versions): Service
    {
        $record = $versions[$this->recordLocale()] ?? throw new LogicException('A service of a demo set needs a version in the default language.');
        $service = Service::query()->firstOrCreate(['slug' => $record['slug']], [...$record, 'published' => true]);

        if ($service->wasRecentlyCreated) {
            $service->forceFill(['position' => $position])->save();
        }

        foreach ($this->translationsOf($versions) as $locale => $values) {
            $service->translations()->firstOrCreate(['locale' => $locale], $values);
        }

        return $service;
    }

    /**
     * A project without a version in the default language is left out: the
     * record itself holds that language.
     *
     * @param  array<string, array<string, mixed>>  $versions  Field values by language, `slug` included.
     * @param  list<Service>  $services
     */
    protected function project(int $position, array $versions, array $services, ?int $coverId = null, bool $published = true): ?Project
    {
        $record = $versions[$this->recordLocale()] ?? null;

        if ($record === null) {
            return null;
        }

        $project = Project::query()->firstOrCreate(['slug' => $record['slug']], [
            ...$record,
            'published' => $published,
            'cover_media_id' => $coverId,
        ]);

        if ($project->wasRecentlyCreated) {
            $project->forceFill(['position' => $position])->save();
            $project->services()->sync(array_map(fn (Service $service): int => $service->id, $services));
        }

        foreach ($this->translationsOf($versions) as $locale => $values) {
            $project->translations()->firstOrCreate(['locale' => $locale], $values);
        }

        return $project;
    }

    /**
     * A published page built from sections.
     *
     * @param  array<string, array{title: string, slug: string, description: string, sections: list<array{0: HomeSectionType, 1: Data}>}>  $versions
     */
    protected function page(array $versions): Page
    {
        $existing = PageTranslation::query()->whereIn('slug', array_column($versions, 'slug'))->first();

        if ($existing !== null) {
            return $existing->page;
        }

        $page = Page::query()->create(['layout_mode' => 'sections']);

        foreach ($versions as $locale => $version) {
            $page->translations()->create([
                'locale' => $locale,
                'title' => $version['title'],
                'slug' => $version['slug'],
                'meta_description' => $version['description'],
                'body' => RichText::doc(RichText::paragraph($version['description'])),
                'status' => PublicationStatus::Published,
                'published_at' => now(),
            ]);

            foreach ($version['sections'] as $index => [$type, $content]) {
                $page->sections()->create([
                    'locale' => $locale,
                    'type' => $type,
                    'position' => $index + 1,
                    'enabled' => true,
                    'content' => $content,
                ]);
            }
        }

        return $page;
    }

    /**
     * Enabled home sections in the given order; DatabaseSeeder adds the
     * other types disabled.
     *
     * @param  list<array{0: HomeSectionType, 1: Data}>  $sections
     */
    protected function homeSections(string $locale, array $sections): void
    {
        foreach ($sections as $index => [$type, $content]) {
            HomeSection::query()->firstOrCreate(
                ['locale' => $locale, 'type' => $type],
                ['position' => $index + 1, 'enabled' => true, 'content' => $content],
            );
        }
    }

    /**
     * A menu that already has an item is left untouched (the same rule as
     * NavigationMenuSeeder).
     *
     * @param  list<array<string, mixed>>  $items
     */
    protected function menu(MenuLocation $location, string $locale, array $items): void
    {
        if (MenuItem::query()->where('location', $location->value)->where('locale', $locale)->exists()) {
            return;
        }

        foreach ($items as $index => $attributes) {
            MenuItem::query()->create([...$attributes, 'location' => $location, 'locale' => $locale, 'position' => $index + 1]);
        }
    }

    /**
     * @template TValues of array<string, mixed>
     *
     * @param  array<string, TValues>  $versions
     * @return array<string, TValues>
     */
    private function translationsOf(array $versions): array
    {
        return array_diff_key($versions, [$this->recordLocale() => true]);
    }
}
```

## Krok 5 — `NeutralDemoSeeder` na bazie

1. `class NeutralDemoSeeder extends DemoSetSeeder` (import `Database\Seeders\Demo\DemoSetSeeder` i `Database\Seeders\Demo\RichText`).
2. Dodaj:

```php
    protected function locales(): array
    {
        return self::LOCALES;
    }
```

3. Usuń metody `menu()`, `service()` i `project()`. Zostają w klasie bazowej.
4. W `catalog()` zmień wywołania (teksty bez zmian, dochodzi `slug` w każdej wersji językowej):

| Było | Ma być |
| --- | --- |
| `$this->service('consulting', 1, ['en' => ['name' => …` | `$this->service(1, ['en' => ['slug' => 'consulting', 'name' => …` |
| `$this->service('implementation', 2, ['en' => [` | `$this->service(2, ['en' => ['slug' => 'implementation',` |
| `$this->project('riverside-office', 1, true, 'office', [$consulting, $delivery], ['en' => [ … ], 'pl' => [ … ]]);` | `$this->project(1, ['en' => ['slug' => 'riverside-office', … ], 'pl' => [ … ]], [$consulting, $delivery], DemoMediaSeeder::assetId('office'));` |
| `$this->project('workshop-series', 2, true, 'workshop', [$consulting], ['en' => [ … ]]);` | `$this->project(2, ['en' => ['slug' => 'workshop-series', … ]], [$consulting], DemoMediaSeeder::assetId('workshop'));` |
| `$this->project('autumn-launch', 3, false, null, [$delivery], ['en' => [ … ], 'pl' => [ … ]]);` | `$this->project(3, ['en' => ['slug' => 'autumn-launch', … ], 'pl' => [ … ]], [$delivery], published: false);` |

5. W `portfolio()` lista slugów obejmuje oba języki, bo rekord może być polski: `['riverside-office', 'biuro-nad-rzeka', 'workshop-series', 'autumn-launch', 'jesienne-otwarcie']`.
6. W `home()` zamień wewnętrzną pętlę `foreach ($sections as …)` na `$this->homeSections($locale, $sections);`.
7. Zamień `body()` na:

```php
    /**
     * A rich text body: one paragraph and two images of the set.
     *
     * @return array<string, mixed>
     */
    private function body(string $text, string $alt): array
    {
        return RichText::doc(
            RichText::paragraph($text),
            RichText::image(DemoMediaSeeder::assetId('office'), $alt),
            RichText::image(DemoMediaSeeder::assetId('workshop'), ''),
        );
    }
```

8. Usuń nieużywane importy. Komentarz klasy: zdanie „Idempotent: …” skróć do „Idempotent, see DemoSetSeeder.”

## Krok 6 — konfiguracja i `.gitignore`

W `config/demo.php`, po tablicy `seeders`:

```php
    /*
    |--------------------------------------------------------------------------
    | Photos of the demo sets
    |--------------------------------------------------------------------------
    |
    | Directory with one subdirectory per set. Photos are licensed files kept
    | out of Git; a missing one is replaced by a generated placeholder. On a
    | server point it at a shared directory, outside the release.
    |
    */

    'images_path' => env('DEMO_IMAGES_PATH') ?: dirname(__DIR__).'/database/demo-images',
```

Nie używaj `database_path()`: test czyta ten plik przed startem aplikacji.

W `.gitignore` dopisz:

```
/database/demo-images/**/*.jpg
```

## Krok 7 — weryfikacja i commit

```bash
make composer ARGS='exec pint -- --dirty --format agent'
```

```bash
make test ARGS='--filter=DemoSetsTest'
```

```bash
make test ARGS='--filter=NeutralDemoSeederTest'
```

```bash
make test ARGS='--filter=DemoSetTest'
```

```bash
make test ARGS='--filter=InitProjectCommandTest'
```

```bash
make check
```

```bash
make e2e ARGS='demo-set.spec.ts'
```

Commit:

```
refactor(demo): share one base and contract test between demo sets
```

## Kryteria akceptacji

- [ ] `NeutralDemoSeederTest`, `DemoSetTest` i `demo-set.spec.ts` przechodzą bez zmian w ich plikach.
- [ ] Zestaw dopisany do `config/demo.php` jest automatycznie objęty `DemoSetsTest`.
- [ ] Przy `APP_PUBLIC_DEFAULT=pl` rekord zestawu `neutral` jest polski, a angielski jest tłumaczeniem.
- [ ] Plik JPEG w katalogu zestawu zastępuje planszę; zły typ albo plik powyżej 1,5 MB przerywa zasiew z nazwą pliku.

## Ograniczenia tego planu

- Tekst alternatywny okładki, hero i portretu jest jeden na zasób (język rekordu). Osobne alty na język ma tylko treść rich text.
- Istniejący zasób nie zmienia się po podmianie pliku. Nowe zdjęcia pojawiają się po przebudowie bazy (`demo:reset` na instalacji demo).
- `app:init-project --remove-demo` nie usuwa treści zestawów demo, tak jak dziś nie usuwa usług i realizacji zestawu `neutral`.
- `DemoSetsTest` sprawdza adresy `/` i `/pl`, więc zakłada zestaw PL/EN.

## Warunki zatrzymania

- test linków jest czerwony na kodzie sprzed zmian;
- `NeutralDemoSeederTest` wymaga edycji;
- PHPStan wymaga osłabienia konfiguracji albo wpisu w baseline;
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
Wykonaj plan docs/superpowers/plans/2026-12-15-forma-pr3-demo-foundation-plan.md w repozytorium starter.
Najważniejsze:
1. Gałąź refactor/demo-set-foundation od origin/develop.
2. Nie edytuj NeutralDemoSeederTest, DemoSetTest ani demo-set.spec.ts; mają przejść bez zmian.
3. Queue::fake() przechwytuje też dispatchSync: w testach config(['queue.default' => 'null']).
4. Dwa z czterech nowych testów są zielone od początku; tabela w kroku 1 mówi które i dlaczego.
5. DemoMediaSeeder::ASSETS oraz parametry $only i $sync zostają bez zmian.
6. config/demo.php nie może wołać database_path() (dataset testu czyta plik przed startem aplikacji).
7. Martwy link znaleziony na starym kodzie = stop i raport.
8. Nie uruchamiaj db:seed, migrate:fresh ani demo:reset na lokalnej bazie.
Jeden commit: refactor(demo): share one base and contract test between demo sets
Bez pushu i PR. Na końcu raport w formacie z planu.
```
