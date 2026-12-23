<?php

use App\Actions\Home\EnsureHomeSections;
use App\Contracts\Settings\UpdatesSiteName;
use App\Data\Home\HeroContentData;
use App\Enums\AuditAction;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Support\Env\EnvFileEditor;
use Database\Seeders\ArticleSeeder;
use Database\Seeders\ContactMessageSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContent;
use Database\Seeders\DemoMediaSeeder;
use Database\Seeders\HomeSectionSeeder;
use Database\Seeders\LegalPageSeeder;
use Database\Seeders\NavigationMenuSeeder;
use Database\Seeders\PageSeeder;
use Database\Seeders\TagSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Psr\Log\NullLogger;

const INIT_ENV = "APP_NAME=Laravel\n# keep this comment\nAPP_PUBLIC_LOCALES=en,pl,de\nAPP_ENV=local\n";

/**
 * Options of a complete, valid run.
 *
 * @return array<string, mixed>
 */
function initOptions(array $overrides = []): array
{
    return [
        '--name' => 'Acme',
        '--locales' => 'pl,en',
        '--default-locale' => 'pl',
        '--admin-email' => 'owner@example.test',
        '--admin-name' => 'Owner',
        '--no-interaction' => true,
        ...$overrides,
    ];
}

/**
 * Run the command and return its exit code and output.
 *
 * @return array{0: int, 1: string}
 */
function runInit(array $overrides = []): array
{
    $exitCode = Artisan::call('app:init-project', initOptions($overrides));

    return [$exitCode, Artisan::output()];
}

/**
 * Seed the sample account and sample content like `DatabaseSeeder` does locally.
 */
function seedDemo(): void
{
    User::factory()->admin()->create(['name' => DemoContent::USER_NAME, 'email' => DemoContent::USER_EMAIL]);
    test()->seed([PageSeeder::class, ArticleSeeder::class]);
}

/**
 * @return array{users: int, audit: int, pages: int, articles: int}
 */
function recordCounts(): array
{
    return [
        'users' => User::query()->count(),
        'audit' => AuditLog::query()->count(),
        'pages' => Page::query()->count(),
        'articles' => Article::query()->count(),
    ];
}

beforeEach(function () {
    Notification::fake();
    Mail::fake();

    $this->envPath = tempnam(sys_get_temp_dir(), 'init-env-');
    file_put_contents($this->envPath, INIT_ENV);
    $this->app->instance(EnvFileEditor::class, new EnvFileEditor($this->envPath));

    $this->siteName = new class implements UpdatesSiteName
    {
        public ?string $stored = null;

        /** @var list<string> */
        public array $calls = [];

        public function isAvailable(): bool
        {
            return true;
        }

        public function currentSiteName(): ?string
        {
            return $this->stored;
        }

        public function updateSiteName(string $name): bool
        {
            $this->calls[] = $name;
            $changed = $this->stored !== $name;
            $this->stored = $name;

            return $changed;
        }
    };
    $this->app->instance(UpdatesSiteName::class, $this->siteName);
});

afterEach(function () {
    foreach ([$this->envPath, ...glob($this->envPath.'.backup-*')] as $path) {
        @unlink($path);
    }
});

test('a dry run shows the plan without any effect', function () {
    Queue::fake();
    seedDemo();
    $before = recordCounts();

    [$exitCode, $output] = runInit(['--dry-run' => true, '--remove-demo' => true, '--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Planned change')->toContain('Dry run')->toContain('delete 2')
        ->and(recordCounts())->toBe($before)
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and(glob($this->envPath.'.backup-*'))->toBe([])
        ->and($this->siteName->calls)->toBe([]);
    Notification::assertNothingSent();
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

test('a run creates the administrator with a queued invitation and never prints a secret', function () {
    Log::spy();
    // The new administrator is a security event; a spy has no channel to write it to.
    Log::shouldReceive('channel')->with('security')->andReturn(new NullLogger);

    [$exitCode, $output] = runInit();

    $administrator = User::query()->where('email', 'owner@example.test')->sole();

    expect($exitCode)->toBe(0)
        ->and($administrator->role)->toBe(UserRole::Admin->value)
        ->and($administrator->name)->toBe('Owner')
        ->and($output)->toContain('Invitation queued for owner@example.test')
        ->and($output)->not->toContain('reset-password')->not->toContain('token')->not->toContain('password')
        ->and($this->siteName->calls)->toBe(['Acme'])
        ->and(AuditLog::query()->where('subject_id', $administrator->id)->value('actor_id'))->toBeNull();
    Notification::assertSentTo($administrator, AccountInvitation::class);
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('debug');
    Log::shouldNotHaveReceived('warning');
    Log::shouldNotHaveReceived('error');
});

test('a second run skips every step', function () {
    seedDemo();
    $this->app['env'] = 'local';
    runInit(['--remove-demo' => true, '--write-env' => true, '--force' => true]);
    $before = recordCounts();
    $backups = glob($this->envPath.'.backup-*');
    $env = file_get_contents($this->envPath);

    [$exitCode, $output] = runInit(['--remove-demo' => true, '--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(0)
        ->and(recordCounts())->toBe($before)
        ->and(glob($this->envPath.'.backup-*'))->toBe($backups)
        ->and(file_get_contents($this->envPath))->toBe($env)
        ->and($output)->not->toContain('update')->not->toContain('create 1')->not->toContain('delete');
    Notification::assertSentTimes(AccountInvitation::class, 1);
});

test('an existing administrator is kept and no account is created', function () {
    User::factory()->admin()->create(['email' => 'boss@example.test']);
    $before = recordCounts();

    [$exitCode, $output] = runInit();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('already exists')
        ->and(recordCounts())->toBe($before)
        ->and(User::query()->where('email', 'owner@example.test')->exists())->toBeFalse();
    Notification::assertNothingSent();
});

test('an e-mail of an existing non-administrator is refused without changes', function () {
    $editor = User::factory()->editor()->create(['email' => 'owner@example.test']);
    $before = recordCounts();

    [$exitCode, $output] = runInit(['--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(1)
        ->and($output)->toContain('app:user-role')
        ->and($editor->refresh()->role)->toBe(UserRole::Editor->value)
        ->and(recordCounts())->toBe($before)
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and($this->siteName->calls)->toBe([]);
    Notification::assertNothingSent();
});

test('without --write-env the language lines are only printed', function () {
    $this->app['env'] = 'local';

    [, $output] = runInit();

    expect($output)->toContain("APP_PUBLIC_LOCALES=pl,en\nAPP_PUBLIC_DEFAULT=pl\nAPP_PUBLIC_FALLBACK=pl")
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and(glob($this->envPath.'.backup-*'))->toBe([]);
});

test('sign-up is switched off unless --enable-registration is given', function () {
    $this->app['env'] = 'local';

    [, $default] = runInit();
    [, $enabled] = runInit(['--enable-registration' => true]);

    expect($default)->toContain('APP_REGISTRATION_ENABLED=false')
        ->and($enabled)->toContain('APP_REGISTRATION_ENABLED=true');
});

test('the chosen theme is printed as APP_THEME', function () {
    $this->app['env'] = 'local';

    [, $output] = runInit(['--theme' => 'ocean']);

    expect($output)->toContain('APP_THEME=ocean');
});

test('declining the confirmation leaves .env untouched', function () {
    $this->app['env'] = 'local';

    $this->artisan('app:init-project', [...initOptions(['--write-env' => true]), '--no-interaction' => false])
        ->expectsConfirmation('Write APP_PUBLIC_LOCALES, APP_PUBLIC_DEFAULT, APP_PUBLIC_FALLBACK, APP_REGISTRATION_ENABLED, APP_THEME to .env?', 'no')
        ->assertSuccessful();

    expect(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and(glob($this->envPath.'.backup-*'))->toBe([]);
});

test('a confirmed write backs up .env and changes only the language keys', function () {
    $this->app['env'] = 'local';

    $this->artisan('app:init-project', [...initOptions(['--write-env' => true]), '--no-interaction' => false])
        ->expectsConfirmation('Write APP_PUBLIC_LOCALES, APP_PUBLIC_DEFAULT, APP_PUBLIC_FALLBACK, APP_REGISTRATION_ENABLED, APP_THEME to .env?', 'yes')
        ->expectsOutputToContain('make restart')
        ->assertSuccessful();

    $backups = glob($this->envPath.'.backup-*');

    expect($backups)->toHaveCount(1)
        ->and(file_get_contents($backups[0]))->toBe(INIT_ENV)
        ->and(fileperms($backups[0]) & 0777)->toBe(0600)
        ->and(file_get_contents($this->envPath))->toBe(
            "APP_NAME=Laravel\n# keep this comment\nAPP_PUBLIC_LOCALES=pl,en\nAPP_ENV=local\nAPP_PUBLIC_DEFAULT=pl\nAPP_PUBLIC_FALLBACK=pl\nAPP_REGISTRATION_ENABLED=false\nAPP_THEME=studio\n",
        );
});

test('.env is not written outside the local environment', function () {
    [, $output] = runInit(['--write-env' => true, '--force' => true]);

    expect($output)->toContain('only in the local environment')
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV);
});

test('the command refuses to run in production', function () {
    $this->app['env'] = 'production';

    [$exitCode, $output] = runInit(['--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(1)
        ->and($output)->toContain('only in the local or testing environment')
        ->and(User::query()->count())->toBe(0)
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and($this->siteName->calls)->toBe([]);
    Notification::assertNothingSent();
});

test('invalid input is rejected without effects', function (array $overrides, string $message) {
    $this->app['env'] = 'local';

    [$exitCode, $output] = runInit([...$overrides, '--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(2)
        ->and($output)->toContain($message)
        ->and(User::query()->count())->toBe(0)
        ->and(file_get_contents($this->envPath))->toBe(INIT_ENV)
        ->and($this->siteName->calls)->toBe([]);
    Notification::assertNothingSent();
})->with([
    'language outside the registry' => [['--locales' => 'pl,xx'], 'xx is not in the localization registry'],
    'default outside the chosen languages' => [['--default-locale' => 'de'], 'default language must be one of'],
    'unknown theme' => [['--theme' => 'neon'], 'theme'],
    'invalid e-mail' => [['--admin-email' => 'not-an-email'], 'admin email'],
    'missing value without interaction' => [['--name' => null], 'Missing required values: --name'],
    'missing administrator without an administrator' => [['--admin-email' => null], 'Missing required values: --admin-email'],
]);

test('an existing administrator makes the administrator options optional', function () {
    User::factory()->admin()->create(['email' => 'boss@example.test']);
    $before = recordCounts();

    [$exitCode, $output] = runInit(['--admin-email' => null, '--admin-name' => null]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('already exists')
        ->and(recordCounts())->toBe($before);
    Notification::assertNothingSent();
});

test('a given administrator e-mail is validated even when an administrator exists', function () {
    User::factory()->admin()->create(['email' => 'boss@example.test']);

    [$exitCode] = runInit(['--admin-email' => 'not-an-email']);

    expect($exitCode)->toBe(2)
        ->and($this->siteName->calls)->toBe([]);
});

test('a backup never overwrites an earlier backup from the same second', function () {
    $this->freezeTime();
    $editor = new EnvFileEditor($this->envPath);

    $first = $editor->backup();
    $editor->write(['APP_PUBLIC_DEFAULT' => 'pl']);
    $second = $editor->backup();

    expect($second)->not->toBe($first)
        ->and(file_get_contents($first))->toBe(INIT_ENV)
        ->and(file_get_contents($second))->toBe(INIT_ENV.'APP_PUBLIC_DEFAULT=pl'."\n")
        ->and(fileperms($second) & 0777)->toBe(0600);
});

test('--remove-demo removes only unedited registry records and then the sample account', function () {
    seedDemo();
    $ownPage = Page::factory()->published()->create();
    $editedTranslation = PageTranslation::query()->where('slug', DemoContent::PAGES['upcoming']['en'])->sole();
    $this->travel(1)->minutes();
    $editedTranslation->update(['title' => 'Edited offer']);

    [$exitCode, $output] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('edited after seeding — kept')
        ->and(Page::query()->pluck('id')->sort()->values()->all())->toBe(collect([$ownPage->id, $editedTranslation->page_id])->sort()->values()->all())
        ->and(Article::query()->count())->toBe(0)
        ->and(Article::withTrashed()->count())->toBe(0)
        ->and(User::query()->where('email', DemoContent::USER_EMAIL)->exists())->toBeFalse()
        ->and(User::query()->where('email', 'owner@example.test')->sole()->role)->toBe(UserRole::Admin->value);
});

test('the site name is stored in the site settings with an audit entry and APP_NAME is kept', function () {
    $this->app->forgetInstance(UpdatesSiteName::class);
    $this->app['env'] = 'local';

    [$exitCode, $output] = runInit(['--write-env' => true, '--force' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Brand: site name updated.')
        ->and(SiteSetting::query()->sole()->site_name)->toBe('Acme')
        ->and(AuditLog::query()->where('action', AuditAction::SiteSettingsUpdated)->sole()->actor_id)->toBeNull()
        ->and(file_get_contents($this->envPath))->toContain("APP_NAME=Laravel\n");
});

test('a dry run does not store the site name', function () {
    $this->app->forgetInstance(UpdatesSiteName::class);

    [$exitCode, $output] = runInit(['--dry-run' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('site name → Acme')
        ->and(SiteSetting::query()->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', AuditAction::SiteSettingsUpdated)->exists())->toBeFalse();
});

test('a second run keeps the stored site name without another audit entry', function () {
    $this->app->forgetInstance(UpdatesSiteName::class);
    runInit();
    $version = SiteSetting::query()->sole()->updated_at;
    $this->travel(1)->minutes();

    [$exitCode, $output] = runInit();

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('Brand: site name unchanged — skipped.')
        ->and(SiteSetting::query()->sole()->updated_at?->equalTo($version))->toBeTrue()
        ->and(AuditLog::query()->where('action', AuditAction::SiteSettingsUpdated)->count())->toBe(1);
});

test('missing values are asked for interactively', function () {
    $this->artisan('app:init-project', ['--locales' => 'en', '--default-locale' => 'en'])
        ->expectsQuestion('Site name', 'Acme')
        ->expectsQuestion('Administrator e-mail', 'owner@example.test')
        ->expectsQuestion('Administrator name', 'Owner')
        ->expectsOutputToContain('Invitation queued for owner@example.test')
        ->assertSuccessful();

    expect($this->siteName->calls)->toBe(['Acme']);
});

test('a user page that shares one sample slug is kept', function () {
    $page = Page::factory()->create();
    PageTranslation::factory()->published()->for($page)->create(['locale' => 'en', 'slug' => DemoContent::PAGES['about']['en']]);

    runInit(['--remove-demo' => true]);

    expect(Page::query()->whereKey($page->id)->exists())->toBeTrue();
});

test('sample menu items are removed through the audited menu action', function () {
    seedDemo();
    test()->seed(NavigationMenuSeeder::class);
    $seeded = MenuItem::query()->count();

    [$exitCode, $output] = runInit(['--remove-demo' => true]);

    expect($seeded)->toBeGreaterThan(0)
        ->and($exitCode)->toBe(0)
        ->and($output)->toContain(sprintf('Demo menu items: %d removed.', $seeded))
        ->and(MenuItem::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', AuditAction::NavigationItemDeleted)->count())->toBe($seeded)
        ->and(Page::query()->count())->toBe(0);
});

test('an edited or added menu item is kept', function () {
    test()->seed(NavigationMenuSeeder::class);
    $edited = MenuItem::query()->where('location', MenuLocation::Header)->where('locale', 'en')->where('type', MenuItemType::ArticleIndex)->sole();
    $this->travel(1)->minutes();
    $edited->update(['label' => 'Our news']);
    $own = MenuItem::factory()->create(['location' => MenuLocation::Header, 'locale' => 'en', 'position' => 3]);

    [$exitCode, $output] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('was edited after seeding — kept')
        ->and(MenuItem::query()->pluck('id')->sort()->values()->all())->toBe(collect([$edited->id, $own->id])->sort()->values()->all());
});

test('sample home sections are reset to hidden placeholders, edited ones are kept', function () {
    test()->seed(HomeSectionSeeder::class);
    $total = HomeSection::query()->count();
    $edited = HomeSection::query()->where('locale', 'en')->where('type', HomeSectionType::Hero)->sole();
    $this->travel(1)->minutes();
    $edited->update(['content' => new HeroContentData(title: 'Our own hero')]);

    [$exitCode, $output] = runInit(['--remove-demo' => true]);

    $sections = HomeSection::query()->get();
    $reset = $sections->reject(fn (HomeSection $section): bool => $section->is($edited));

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('reset to placeholders and hidden')->toContain('"en/hero" was edited after seeding — kept')
        ->and($sections)->toHaveCount($total)
        ->and($edited->refresh()->enabled)->toBeTrue()
        ->and($edited->content->toArray())->toBe((new HeroContentData(title: 'Our own hero'))->toArray())
        ->and($reset->every(fn (HomeSection $section): bool => ! $section->enabled
            && $section->content->toArray() === EnsureHomeSections::placeholder($section->type, $section->locale)->toArray()))->toBeTrue()
        ->and(AuditLog::query()->where('action', AuditAction::HomeSectionToggled)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', AuditAction::HomeSectionUpdated)->exists())->toBeTrue();

    [, $secondOutput] = runInit(['--remove-demo' => true]);

    expect($secondOutput)->not->toContain('reset unedited');
});

test('a dry run leaves sample menus and home sections untouched', function () {
    seedDemo();
    test()->seed([NavigationMenuSeeder::class, HomeSectionSeeder::class]);
    $menu = MenuItem::query()->orderBy('id')->get()->toArray();
    $sections = HomeSection::query()->orderBy('id')->get()->toArray();
    $audit = AuditLog::query()->count();

    [$exitCode, $output] = runInit(['--dry-run' => true, '--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and($output)->toContain('remove unedited sample menu items')->toContain('reset unedited sample home sections')
        ->and(MenuItem::query()->orderBy('id')->get()->toArray())->toBe($menu)
        ->and(HomeSection::query()->orderBy('id')->get()->toArray())->toBe($sections)
        ->and(AuditLog::query()->count())->toBe($audit);
});

test('--remove-demo removes the whole local sample data set', function () {
    $this->app['env'] = 'local';
    Queue::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    test()->seed(DatabaseSeeder::class);

    [$exitCode, $output] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and(substr_count($output, 'kept'))->toBe(2)
        ->and(substr_count($output, 'Demo media: "'))->toBe(2)
        ->and(User::query()->pluck('email')->all())->toBe(['owner@example.test'])
        // Legal pages are not demo content and survive --remove-demo.
        ->and(Page::query()->count())->toBe(count(LegalPageSeeder::SLUGS))
        ->and(Article::query()->exists())->toBeFalse()
        ->and(MediaAsset::query()->pluck('id')->sort()->values()->all())->toBe(collect([SiteSetting::query()->value('logo_media_id'), SiteSetting::query()->value('og_image_media_id')])->sort()->values()->all())
        ->and(Faq::query()->exists())->toBeFalse()
        ->and(ContactMessage::query()->exists())->toBeFalse()
        ->and(MenuItem::query()->exists())->toBeFalse()
        ->and(HomeSection::query()->where('enabled', true)->exists())->toBeFalse();
});

test('--remove-demo keeps real contact messages that resemble the generated sample enquiries', function () {
    test()->seed(ContactMessageSeeder::class);
    $real = collect([
        ContactMessage::factory()->create(['email' => 'lead-001@example.org', 'locale' => 'pl', 'message' => 'Prawdziwe zapytanie od klienta.']),
        ContactMessage::factory()->create(['email' => 'lead-1@example.org', 'locale' => 'pl', 'message' => 'Proszę o wycenę strony firmowej.']),
        ContactMessage::factory()->create(['email' => 'lead-002@example.com', 'locale' => 'pl', 'message' => 'Proszę o wycenę strony firmowej.']),
        ContactMessage::factory()->create(['email' => 'client@firma.pl']),
    ]);

    [$exitCode] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and(ContactMessage::query()->pluck('id')->sort()->values()->all())->toBe($real->pluck('id')->sort()->values()->all());
});

test('--remove-demo keeps sample media still used by kept content or the site settings', function () {
    Queue::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    test()->seed(DemoMediaSeeder::class);
    $cover = DemoMediaSeeder::assetId('landscape');
    $logo = DemoMediaSeeder::assetId('square');
    $inBody = DemoMediaSeeder::assetId('portrait');
    Article::factory()->published()->create(['cover_media_id' => $cover]);
    PageTranslation::factory()->published()->create(['body' => [
        'type' => 'doc',
        'content' => [['type' => 'image', 'attrs' => ['mediaId' => $inBody, 'alt' => '']]],
    ]]);
    SiteSetting::query()->insert(['id' => SiteSetting::SINGLETON_ID, 'site_name' => 'Owner site', 'logo_media_id' => $logo]);

    [$exitCode] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and(MediaAsset::query()->pluck('id')->sort()->values()->all())->toBe(collect([$cover, $logo, $inBody])->sort()->values()->all())
        ->and(Article::query()->value('cover_media_id'))->toBe($cover)
        ->and(SiteSetting::query()->value('logo_media_id'))->toBe($logo);
});

test('--remove-demo deletes the sample tags with an audit entry and keeps a renamed one', function () {
    seedDemo();
    test()->seed(TagSeeder::class);
    $this->travel(1)->minutes();
    Tag::query()->where('slug', 'news')->sole()->update(['name' => ['en' => 'Company news']]);

    [$exitCode] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and(Tag::query()->pluck('slug')->all())->toBe(['news'])
        ->and(AuditLog::query()->where('action', AuditAction::TagDeleted)->count())->toBe(count(TagSeeder::TAGS) - 1);
});

test('--remove-demo keeps sample media referenced from a markdown body', function () {
    Queue::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    test()->seed(DemoMediaSeeder::class);
    $inMarkdown = DemoMediaSeeder::assetId('portrait');
    PageTranslation::factory()->published()->create([
        'body' => null,
        'body_markdown' => "![A photo](media:{$inMarkdown})",
    ]);

    [$exitCode] = runInit(['--remove-demo' => true]);

    expect($exitCode)->toBe(0)
        ->and(MediaAsset::query()->pluck('id')->all())->toBe([$inMarkdown]);
});
