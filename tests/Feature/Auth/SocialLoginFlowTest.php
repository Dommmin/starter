<?php

use App\Models\SocialIdentity;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Event;
use Laravel\Fortify\Features;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

/**
 * @param  Closure(): SocialiteUser|Throwable  $outcome
 */
function fakeProvider(string $name, Closure|Throwable $outcome): void
{
    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->andReturnUsing(function () use ($outcome): SocialiteUser {
        throw_if($outcome instanceof Throwable, $outcome);

        return $outcome();
    });
    $driver->shouldReceive('redirect')->andReturn(new SymfonyRedirect("https://{$name}.example/authorize"));
    Socialite::shouldReceive('driver')->with($name)->andReturn($driver);
}

function githubPerson(string $id = '42', ?string $email = 'dev@example.com'): SocialiteUser
{
    return (new SocialiteUser)->setRaw([])->map(['id' => $id, 'name' => 'Dev Person', 'email' => $email]);
}

beforeEach(function () {
    config([
        'modules.social_login' => true,
        'services.github.scopes' => ['user:email'],
        'fortify.require_two_factor_for_admin' => false,
        'fortify.features' => [...array_diff(config('fortify.features'), [Features::registration()]), Features::registration()],
    ]);
});

test('the routes answer 404 while the module is off and for providers other than Google and GitHub', function () {
    config(['modules.social_login' => false]);
    $this->get('/auth/github')->assertNotFound();
    $this->get('/auth/github/callback')->assertNotFound();

    config(['modules.social_login' => true]);
    $this->get('/auth/facebook')->assertNotFound();
    $this->get('/auth/facebook/callback')->assertNotFound();
});

test('the redirect route sends the visitor to the provider', function () {
    fakeProvider('github', fn () => githubPerson());

    $this->get('/auth/github')->assertRedirect('https://github.example/authorize');
});

test('cancelling at the provider returns to sign-in without asking the provider anything', function () {
    Socialite::shouldReceive('driver')->never();

    $this->get('/auth/github/callback?error=access_denied')
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast.type', 'error');

    $this->assertGuest();
});

test('a failed exchange with the provider returns to sign-in instead of an error page', function (Throwable $failure) {
    fakeProvider('github', $failure);

    $this->get('/auth/github/callback')
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast.type', 'error');

    $this->assertGuest();
})->with([
    'invalid state' => [fn () => new InvalidStateException],
    'provider unreachable' => [fn () => new RuntimeException('connection refused')],
]);

test('a known provider account signs in', function () {
    $identity = SocialIdentity::factory()->create(['provider' => 'github', 'provider_user_id' => '42']);
    fakeProvider('github', fn () => githubPerson());

    $this->get('/auth/github/callback')->assertRedirect('/');

    $this->assertAuthenticatedAs($identity->user);
});

test('a new verified person is registered and signed in', function () {
    Event::fake([Registered::class]);
    fakeProvider('github', fn () => githubPerson('77', 'fresh@example.com'));

    $this->get('/auth/github/callback')->assertRedirect('/');

    $user = User::query()->where('email', 'fresh@example.com')->firstOrFail();
    $this->assertAuthenticatedAs($user);
    Event::assertDispatched(Registered::class, fn (Registered $event): bool => $event->user->is($user));
});

test('an address that already has an account asks for the password and signs nobody in', function () {
    User::factory()->create(['email' => 'dev@example.com']);
    fakeProvider('github', fn () => githubPerson());

    $this->get('/auth/github/callback')
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast.type', 'error');

    $this->assertGuest();
    expect(SocialIdentity::query()->count())->toBe(0);
});

test('a signed-in account links the provider and lands on its profile', function () {
    $user = User::factory()->create();
    fakeProvider('github', fn () => githubPerson('42', null));

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get('/auth/github/callback')
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success');

    expect($user->socialIdentities()->pluck('provider')->all())->toBe(['github']);
});

test('an account with two-factor authentication still has to pass the challenge', function () {
    $user = User::factory()->withTwoFactor()->create();
    SocialIdentity::factory()->for($user)->create(['provider' => 'github', 'provider_user_id' => '42']);
    fakeProvider('github', fn () => githubPerson());

    $this->get('/auth/github/callback')
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->getKey());

    $this->assertGuest();
});

test('a closed site sends a newcomer back to sign-in with a message and creates nothing', function () {
    config(['fortify.features' => array_values(array_diff(config('fortify.features'), [Features::registration()]))]);
    fakeProvider('github', fn () => githubPerson('77', 'fresh@example.com'));

    $this->get('/auth/github/callback')
        ->assertRedirect(route('login'))
        ->assertInertiaFlash('toast.message', __('auth.social.registrationClosed'));

    $this->assertGuest();
    expect(User::query()->where('email', 'fresh@example.com')->exists())->toBeFalse();
});

test('linking a provider to a signed-in account starts with a password confirmation', function () {
    $user = User::factory()->create();
    Socialite::shouldReceive('driver')->never();

    $this->actingAs($user)->get('/auth/github')->assertRedirect(route('password.confirm'));

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time() - config('auth.password_timeout') - 1])
        ->get('/auth/github')->assertRedirect(route('password.confirm'));
});

test('a confirmed session goes on to the provider', function () {
    fakeProvider('github', fn () => githubPerson());

    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()])
        ->get('/auth/github')->assertRedirect('https://github.example/authorize');
});

test('a callback for a signed-in account links nothing without a fresh password confirmation', function (?int $age) {
    $user = User::factory()->create();
    Socialite::shouldReceive('driver')->never();
    $session = $age === null ? [] : ['auth.password_confirmed_at' => time() - $age];

    $this->actingAs($user)->withSession($session)->get('/auth/github/callback')
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.message', __('auth.social.confirmPassword'));

    expect($user->socialIdentities()->count())->toBe(0);
})->with([
    'never confirmed' => [null],
    'confirmed long ago' => [fn () => config('auth.password_timeout') + 60],
]);
