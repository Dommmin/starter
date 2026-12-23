<?php

use App\Actions\Demo\RebuildDemoDatabase;
use App\Models\Article;
use App\Models\CustomTheme;
use App\Models\Faq;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Themes\ThemeResolver;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoContent;
use Database\Seeders\NewsletterSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * Turn the demo on for this test and register its route, which web.php
 * adds only when the demo is on at boot.
 */
function enableDemo(): void
{
    config(['demo.enabled' => true]);
    Route::middleware('web')->group(base_path('routes/demo.php'));
    Route::getRoutes()->refreshNameLookups();
}

test('without the demo there is no one-click demo sign-in and changes work', function () {
    $this->post('/_demo/login')->assertNotFound();
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('demoLoginUrl', null));

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->post(route('admin.faqs.store'), ['question' => 'Q?', 'answer' => 'A.', 'published' => true])->assertRedirect();

    expect(Faq::query()->count())->toBe(1);
});

test('on the demo every change is refused for everyone, with a toast or a 403', function () {
    enableDemo();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->from(route('admin.faqs.create'))
        ->post(route('admin.faqs.store'), ['question' => 'Q?', 'answer' => 'A.', 'published' => true])
        ->assertRedirect(route('admin.faqs.create'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => __('common.demo.blocked')]);

    $this->actingAs($admin)
        ->postJson(route('admin.faqs.store'), ['question' => 'Q?', 'answer' => 'A.', 'published' => true])
        ->assertForbidden()
        ->assertJsonPath('message', __('common.demo.blocked'));

    $this->actingAs($admin)->put(route('user-password.update'), [
        'current_password' => 'password', 'password' => 'new-Password-123', 'password_confirmation' => 'new-Password-123',
    ])->assertRedirect();

    auth()->logout();
    $this->post(route('contact.store'), ['name' => 'Ada', 'email' => 'ada@example.com', 'message' => 'Hi'])->assertRedirect();
    $this->post(route('register.store'), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'Secure-Password-2026!', 'password_confirmation' => 'Secure-Password-2026!']);

    expect(Faq::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'x@example.com')->exists())->toBeFalse();
});

test('on the demo the theme editor shows its sample, but no theme changes', function () {
    enableDemo();
    $theme = CustomTheme::factory()->create(['name' => 'Bakery']);
    $this->actingAs(User::factory()->admin()->create());

    // It answers with the CSS of the sample and stores nothing.
    $this->postJson(route('admin.themes.draft.preview'), ['source' => 'studio', 'settings' => ['primary' => '#b4521e']])
        ->assertOk()
        ->assertJsonStructure(['css']);

    $blocked = ['form' => __('common.demo.blocked')];
    $this->post(route('admin.themes.draft.store'), ['source' => 'studio', 'settings' => []])
        ->assertSessionHasErrors($blocked)
        ->assertSessionMissing(ThemeResolver::DRAFT_KEY);
    $this->post(route('admin.themes.store'), ['source' => 'studio', 'name' => 'New', 'settings' => []])->assertSessionHasErrors($blocked);
    $this->put(route('admin.themes.update', $theme), ['name' => 'Changed', 'settings' => []])->assertSessionHasErrors($blocked);
    $this->delete(route('admin.themes.destroy', $theme))->assertSessionHasErrors($blocked);

    expect(CustomTheme::query()->sole()->name)->toBe('Bakery');
});

test('on the demo a refused form gets an error back, so it cannot report success', function (string $route, array $input) {
    enableDemo();

    $this->from(route('home'))->post(route($route), $input)
        ->assertStatus(303)
        ->assertRedirect(route('home'))
        ->assertSessionHasErrors(['form' => __('common.demo.blocked')]);
})->with([
    'contact form' => ['contact.store', []],
    'newsletter sign-up' => ['newsletter.store', []],
]);

test('on the demo visitors sign in with one click as the sample administrator and out again', function () {
    enableDemo();
    config(['modules.newsletter' => true]);
    $this->seed(DatabaseSeeder::class);
    $demoAdmin = User::query()->where('email', DemoContent::USER_EMAIL)->sole();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('demoLoginUrl', route('demo.login')));

    $this->post(route('demo.login'))->assertRedirect(route('admin.index'));
    $this->assertAuthenticatedAs($demoAdmin);

    $this->get(route('admin.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('demo', true));
    $this->get(route('admin.newsletter.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 18));

    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
})->skip(fn () => ! extension_loaded('gd'), 'The demo seed creates sample images.');

test('signing in with a password still works on the demo', function () {
    enableDemo();
    $user = User::factory()->create(['email' => 'editor@example.com']);

    $this->post(route('login.store'), ['email' => 'editor@example.com', 'password' => 'password'])->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('the demo seeds sample content outside the local environment', function () {
    Queue::fake();
    Notification::fake();
    Storage::fake('media');
    Storage::fake((string) config('media.public_disk'));
    $this->app['env'] = 'production';
    config(['demo.enabled' => true]);

    $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

    expect(User::query()->where('email', DemoContent::USER_EMAIL)->exists())->toBeTrue()
        ->and(Article::query()->count())->toBeGreaterThan(0);
});

test('demo:reset refuses to run outside the demo and changes nothing', function () {
    $this->mock(RebuildDemoDatabase::class, fn (MockInterface $mock) => $mock->shouldNotReceive('handle'));
    $faq = Faq::factory()->create();

    $this->artisan('demo:reset')
        ->expectsOutputToContain('demo:reset runs only on the public demo')
        ->assertFailed();

    expect(Faq::query()->whereKey($faq->id)->exists())->toBeTrue();
});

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

test('a public demo asks search engines not to index it, whatever the panel switch says', function () {
    $this->get(route('home'))->assertOk()->assertHeaderMissing('X-Robots-Tag');

    enableDemo();

    $this->get(route('home'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect(app(SiteSettingsRepository::class)->isNoindexSwitchOn())->toBeFalse();
});

test('demo:reset runs at the configured minute of every hour', function (?int $minute, string $expression) {
    if ($minute !== null) {
        config(['demo.reset_minute' => $minute]);
    }

    // The schedule reads the minute when routes/console.php is loaded.
    app()->forgetInstance(Schedule::class);
    ScheduleFacade::clearResolvedInstance(Schedule::class);
    require base_path('routes/console.php');

    $event = collect(app(Schedule::class)->events())
        ->sole(fn (Event $event): bool => str_contains((string) $event->command, 'demo:reset'));

    expect($event->expression)->toBe($expression);
})->with([
    'default' => [null, '0 * * * *'],
    'configured' => [17, '17 * * * *'],
]);

test('the reset minute from the environment stays within the hour', function (?string $value, int $minute) {
    $previous = $_SERVER['DEMO_RESET_MINUTE'] ?? null;
    unset($_SERVER['DEMO_RESET_MINUTE']);

    if ($value !== null) {
        $_SERVER['DEMO_RESET_MINUTE'] = $value;
    }

    try {
        expect((require config_path('demo.php'))['reset_minute'])->toBe($minute);
    } finally {
        unset($_SERVER['DEMO_RESET_MINUTE']);

        if ($previous !== null) {
            $_SERVER['DEMO_RESET_MINUTE'] = $previous;
        }
    }
})->with([
    'unset' => [null, 0],
    'inside the range' => ['17', 17],
    'above the range' => ['75', 59],
    'below the range' => ['-3', 0],
]);

test('the public demo includes stable synthetic newsletter subscribers without sending mail', function () {
    enableDemo();
    config(['modules.newsletter' => true]);
    Notification::fake();
    Queue::fake();

    $this->seed(NewsletterSeeder::class);
    $this->seed(NewsletterSeeder::class);

    expect(NewsletterSubscriber::query()->count())->toBe(18)
        ->and(NewsletterSubscriber::query()->distinct()->count('status'))->toBe(5);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
});

test('the newsletter demo seeder does not create samples on a normal installation', function () {
    config(['demo.enabled' => false, 'modules.newsletter' => true]);

    $this->seed(NewsletterSeeder::class);

    expect(NewsletterSubscriber::query()->count())->toBe(0);
});
