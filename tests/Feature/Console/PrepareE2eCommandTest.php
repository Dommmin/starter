<?php

use App\Enums\HomeSectionType;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use Database\Seeders\HomeSectionSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // The neutral demo set writes its images: keep them off the real disks.
    config(['queue.default' => 'null']);
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    config([
        'e2e.password' => 'synthetic-e2e-password',
        'fortify.require_two_factor_for_admin' => false,
    ]);
});

test('the command prepares verified synthetic admin and editor accounts without 2FA', function () {
    User::factory()->withTwoFactor()->create([
        'email' => 'e2e-editor@example.test',
        'password' => 'previous-password',
    ]);

    $this->artisan('app:e2e-prepare')->assertSuccessful();

    $admin = User::query()->where('email', 'e2e-admin@example.test')->sole();
    $editor = User::query()->where('email', 'e2e-editor@example.test')->sole();

    expect($admin->role)->toBe(UserRole::Admin->value)
        ->and($editor->role)->toBe(UserRole::Editor->value)
        ->and(Hash::check('synthetic-e2e-password', $admin->password))->toBeTrue()
        ->and(Hash::check('synthetic-e2e-password', $editor->password))->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and($editor->two_factor_confirmed_at)->toBeNull()
        ->and($editor->two_factor_secret)->toBeNull();
});

test('accounts-only prepares the two accounts and leaves the content of a demo alone', function () {
    $page = Page::factory()->create();
    $sectionsBefore = HomeSection::query()->count();

    $this->artisan('app:e2e-prepare --accounts-only')->assertSuccessful();

    expect(User::query()->where('email', 'e2e-admin@example.test')->sole()->role)->toBe(UserRole::Admin->value)
        ->and(User::query()->where('email', 'e2e-editor@example.test')->sole()->role)->toBe(UserRole::Editor->value)
        ->and(User::query()->where('email', 'e2e-reader@example.test')->exists())->toBeFalse()
        ->and(Page::query()->whereKey($page->id)->exists())->toBeTrue()
        ->and(HomeSection::query()->count())->toBe($sectionsBefore);
});

test('the admin account can get a neutral name and an admin panel language for screenshots', function () {
    $this->artisan('app:e2e-prepare --accounts-only --admin-name=Administrator --admin-locale=pl')->assertSuccessful();

    $admin = User::query()->where('email', 'e2e-admin@example.test')->sole();
    $editor = User::query()->where('email', 'e2e-editor@example.test')->sole();

    expect($admin->name)->toBe('Administrator')
        ->and($admin->admin_locale)->toBe('pl')
        ->and($editor->name)->toBe('E2E Editor')
        ->and($editor->admin_locale)->toBeNull();
});

test('the command removes only pages and contact messages of previous E2E runs', function () {
    $e2ePage = Page::factory()
        ->has(PageTranslation::factory()->published()->state(['slug' => 'e2e-previous-run']), 'translations')
        ->create();
    $contentPage = Page::factory()
        ->has(PageTranslation::factory()->published()->state(['slug' => 'privacy-policy']), 'translations')
        ->create();
    ContactMessage::factory()->create(['email' => 'e2e-contact-1@example.test']);
    $visitorMessage = ContactMessage::factory()->create(['email' => 'visitor@example.com']);

    $this->artisan('app:e2e-prepare')->assertSuccessful();

    expect(Page::query()->whereKey($e2ePage->id)->exists())->toBeFalse()
        ->and(Page::query()->whereKey($contentPage->id)->exists())->toBeTrue()
        ->and(ContactMessage::query()->pluck('id')->all())->toBe([$visitorMessage->id]);
});

test('the command removes only articles and invited users of previous E2E runs', function () {
    $e2eArticle = Article::factory()
        ->has(ArticleTranslation::factory()->state(['slug' => 'e2e-article-previous-run']), 'translations')
        ->create();
    $contentArticle = Article::factory()
        ->has(ArticleTranslation::factory()->state(['slug' => 'company-news']), 'translations')
        ->create();
    User::factory()->editor()->create(['email' => 'e2e-user-previous-run@example.test']);
    $realUser = User::factory()->create(['email' => 'e2e-user@example.com']);

    $this->artisan('app:e2e-prepare')->assertSuccessful();

    expect(Article::query()->pluck('id')->all())->toBe([$contentArticle->id])
        ->and(Article::query()->whereKey($e2eArticle->id)->exists())->toBeFalse()
        ->and(User::query()->where('email', 'like', 'e2e-user-%')->exists())->toBeFalse()
        ->and(User::query()->whereKey($realUser->id)->exists())->toBeTrue()
        ->and(User::query()->where('email', 'e2e-admin@example.test')->exists())->toBeTrue();
});

test('the command creates the demo home sections on an empty database once', function () {
    $this->artisan('app:e2e-prepare')->assertSuccessful();

    $enabled = HomeSection::query()->where('locale', 'en')->where('enabled', true)->get();
    $contact = $enabled->firstWhere('type', HomeSectionType::Contact);
    $count = HomeSection::query()->count();

    expect($enabled->pluck('type')->all())->toEqualCanonicalizing([
        HomeSectionType::Hero,
        HomeSectionType::Features,
        HomeSectionType::Portfolio,
        HomeSectionType::LatestArticles,
        HomeSectionType::Contact,
        HomeSectionType::Cta,
    ])
        ->and(HomeSection::query()->where('type', HomeSectionType::Portfolio)->where('enabled', true)->get()->map(fn (HomeSection $section): int => count($section->content->projectIds))->all())->toBe([3, 3])
        ->and($contact?->content->toArray())->toBe(HomeSectionSeeder::landingContent(HomeSectionType::Contact, 'en')->toArray())
        ->and($count)->toBeGreaterThan(0);

    $this->artisan('app:e2e-prepare')->assertSuccessful();

    expect(HomeSection::query()->count())->toBe($count);
});

test('the command keeps one scanned PDF ready for the material journey', function () {
    $this->artisan('app:e2e-prepare')->assertSuccessful();
    $this->artisan('app:e2e-prepare')->assertSuccessful();

    $file = MediaAsset::query()->where('mime', 'application/pdf')->sole();

    expect($file->hasPassedScan())->toBeTrue()
        ->and($file->mime)->toBe('application/pdf');
    Storage::disk('media')->assertExists($file->path);
});

test('the command resets the contact rate limit of the browser host', function () {
    $key = md5('contact'.'contact-ip|127.0.0.1');
    RateLimiter::hit($key, 3600);

    $this->artisan('app:e2e-prepare', ['--client-host' => 'localhost'])->assertSuccessful();

    expect(RateLimiter::attempts($key))->toBe(0);
});

test('the command refuses to run outside local and testing', function (string $environment) {
    app()->detectEnvironment(fn () => $environment);

    $this->artisan('app:e2e-prepare')
        ->expectsOutputToContain('only in the local or testing environment')
        ->assertFailed();

    expect(User::query()->where('email', 'like', 'e2e-%')->exists())->toBeFalse();
})->with(['production', 'staging']);

test('the command refuses a missing or short password and required admin 2FA', function (array $config, string $message) {
    config($config);

    $this->artisan('app:e2e-prepare')
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(User::query()->where('email', 'like', 'e2e-%')->exists())->toBeFalse();
})->with([
    'missing password' => [['e2e.password' => null], 'Set E2E_PASSWORD'],
    'short password' => [['e2e.password' => 'short'], 'Set E2E_PASSWORD'],
    'admin 2FA required' => [['fortify.require_two_factor_for_admin' => true], 'ADMIN_REQUIRE_TWO_FACTOR=false'],
]);

test('the command prepares a verified reader without a role and without earlier comments', function () {
    $this->artisan('app:e2e-prepare')->assertSuccessful();
    $reader = User::query()->where('email', 'e2e-reader@example.test')->sole();
    Comment::factory()->for($reader, 'author')->create();
    $other = Comment::factory()->create();

    $this->artisan('app:e2e-prepare')->assertSuccessful();

    expect($reader->fresh()->role)->toBeNull()
        ->and($reader->email_verified_at)->not->toBeNull()
        ->and(Hash::check('synthetic-e2e-password', $reader->password))->toBeTrue()
        ->and(Comment::query()->pluck('id')->all())->toBe([$other->id]);
});
