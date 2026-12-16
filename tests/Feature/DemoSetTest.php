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
use Database\Seeders\DemoSet;
use Database\Seeders\NeutralDemoSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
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
    // A dead default queue: dispatch() would leave variants missing, while
    // dispatchSync() (explicit sync connection) still generates them.
    config(['queue.default' => 'null']);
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
    // Roles come from a migration, so compare with the state before seeding.
    $roles = Role::query()->count();

    expect(fn () => $this->seed(DatabaseSeeder::class))->toThrow(InvalidArgumentException::class, 'Unknown demo set [missing]');

    expect(User::query()->count())->toBe(0)
        ->and(Role::query()->count())->toBe($roles)
        ->and(Service::query()->count())->toBe(0)
        ->and(HomeSection::query()->count())->toBe(0);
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

    // A second run keeps the two assets.
    (new DemoMediaSeeder)->run(app(RecordAuditEvent::class), ['office', 'workshop'], true);
    expect(MediaAsset::query()->count())->toBe(2);
});

/**
 * A directory shaped like database/seeders/Demo: one set.php per subdirectory.
 *
 * @param  array<string, string>  $sets  Directory name => set key.
 */
function demoSetDirectory(array $sets): string
{
    $root = storage_path('framework/testing/demo-sets-'.uniqid());

    foreach ($sets as $directory => $key) {
        File::ensureDirectoryExists("{$root}/{$directory}");
        File::put("{$root}/{$directory}/set.php", "<?php\n\nreturn ['{$key}' => DemoSetTestSeeder::class];\n");
    }

    return $root;
}

test('a set is found by its set.php file', function () {
    $root = demoSetDirectory(['Shop' => 'shop']);

    try {
        expect(DemoSet::discover(['neutral' => NeutralDemoSeeder::class], $root))
            ->toBe(['neutral' => NeutralDemoSeeder::class, 'shop' => DemoSetTestSeeder::class]);
    } finally {
        File::deleteDirectory($root);
    }
});

// The starter ships only `neutral`; an assembled demo tree adds its sets here.
test('the configured list is the built-in set plus the sets in database/seeders/Demo', function () {
    expect(config('demo.seeders'))
        ->toBe(DemoSet::discover(['neutral' => NeutralDemoSeeder::class], database_path('seeders/Demo')));
});

test('a set key used twice stops the loading', function (array $base, array $sets) {
    $root = demoSetDirectory($sets);

    try {
        expect(fn () => DemoSet::discover($base, $root))->toThrow(LogicException::class, 'Demo set [shop] is declared twice');
    } finally {
        File::deleteDirectory($root);
    }
})->with([
    'by two sets' => [[], ['First' => 'shop', 'Second' => 'shop']],
    'by a set and the built-in list' => [['shop' => DemoSetTestSeeder::class], ['First' => 'shop']],
]);

test('every set has its browser journey', function () {
    foreach (array_keys((array) config('demo.seeders')) as $set) {
        expect(base_path("tests/e2e/demo-sets/{$set}.json"))->toBeFile();
    }
});
