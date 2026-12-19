<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\MediaStatus;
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
    // Demos link to the booking page (Cal.com or Calendly), which only exists with an address.
    config(['demo.enabled' => true, 'demo.seeder' => $set, 'booking.url' => 'https://cal.com/demo/visit']);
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
    $definition = ['uuid' => 'de000000-0000-4000-a000-0000000000ff', 'name' => 'photo.jpg', 'mime' => 'image/jpeg', 'width' => 300, 'height' => 200, 'color' => '334155', 'alt' => 'A room', 'status' => MediaStatus::Clean];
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
