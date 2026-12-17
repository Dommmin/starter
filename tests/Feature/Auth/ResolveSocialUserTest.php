<?php

use App\Actions\Auth\ResolveSocialUser;
use App\Enums\SocialLoginOutcome;
use App\Models\SocialIdentity;
use App\Models\User;
use Laravel\Fortify\Features;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * @param  array<string, mixed>  $raw
 */
function remoteUser(string $id, ?string $email, array $raw = [], string $name = 'Remote Person'): SocialiteUser
{
    return (new SocialiteUser)->setRaw($raw)->map(['id' => $id, 'name' => $name, 'email' => $email]);
}

function googleUser(string $id = 'g-1', ?string $email = 'person@example.com', bool $verified = true): SocialiteUser
{
    return remoteUser($id, $email, ['email_verified' => $verified]);
}

beforeEach(function () {
    config([
        'services.github.scopes' => ['user:email'],
        'fortify.features' => [...array_diff(config('fortify.features'), [Features::registration()]), Features::registration()],
    ]);
});

test('a known identity signs in its account, whatever address the provider reports today', function () {
    $identity = SocialIdentity::factory()->create(['provider' => 'google', 'provider_user_id' => 'g-1']);

    $result = app(ResolveSocialUser::class)->handle('google', googleUser('g-1', 'changed@example.com'));

    expect($result->outcome)->toBe(SocialLoginOutcome::LoggedIn)
        ->and($result->user?->is($identity->user))->toBeTrue()
        ->and(User::query()->count())->toBe(1);
});

test('a signed-in account links a provider once', function () {
    $user = User::factory()->create();

    $first = app(ResolveSocialUser::class)->handle('github', remoteUser('42', 'dev@example.com'), $user);
    $again = app(ResolveSocialUser::class)->handle('github', remoteUser('43', 'other@example.com'), $user);

    expect($first->outcome)->toBe(SocialLoginOutcome::Linked)
        ->and($again->outcome)->toBe(SocialLoginOutcome::Rejected)
        ->and($user->socialIdentities()->pluck('provider_user_id')->all())->toBe(['42']);
});

test('a provider account that belongs to someone else cannot be linked', function () {
    $owner = SocialIdentity::factory()->create(['provider' => 'github', 'provider_user_id' => '42']);
    $stranger = User::factory()->create();

    $result = app(ResolveSocialUser::class)->handle('github', remoteUser('42', null), $stranger);

    expect($result->outcome)->toBe(SocialLoginOutcome::Rejected)
        ->and($stranger->socialIdentities()->count())->toBe(0)
        ->and($owner->fresh()?->user_id)->toBe($owner->user_id);
});

test('an address the provider does not vouch for creates nothing', function (string $provider, SocialiteUser $remote) {
    $result = app(ResolveSocialUser::class)->handle($provider, $remote);

    expect($result->outcome)->toBe(SocialLoginOutcome::Rejected)
        ->and($result->user)->toBeNull()
        ->and(User::query()->count())->toBe(0)
        ->and(SocialIdentity::query()->count())->toBe(0);
})->with([
    'google unverified' => ['google', fn () => googleUser(verified: false)],
    'google without address' => ['google', fn () => googleUser(email: null)],
    'github without a verified address' => ['github', fn () => remoteUser('42', null)],
]);

test('GitHub is trusted only while the e-mail scope is requested', function () {
    config(['services.github.scopes' => []]);

    // Without the scope the address would come from the public profile, which GitHub does not verify.
    $result = app(ResolveSocialUser::class)->handle('github', remoteUser('42', 'public@example.com'));

    expect($result->outcome)->toBe(SocialLoginOutcome::Rejected);
});

test('an address that already belongs to an account is never linked by address alone', function (bool $administrator) {
    $factory = $administrator ? User::factory()->admin() : User::factory();
    $factory->create(['email' => 'Taken@Example.com']);

    $result = app(ResolveSocialUser::class)->handle('google', googleUser('g-9', 'taken@example.com'));

    expect($result->outcome)->toBe(SocialLoginOutcome::NeedsPasswordLogin)
        ->and($result->user)->toBeNull()
        ->and(SocialIdentity::query()->count())->toBe(0)
        ->and(User::query()->count())->toBe(1);
})->with([
    'ordinary account' => [false],
    'panel administrator' => [true],
]);

test('a new verified person gets an account with no panel role and a stored identity', function () {
    $result = app(ResolveSocialUser::class)->handle('github', remoteUser('42', 'Newbie@Example.com', name: 'New Person'));

    $user = $result->user;

    expect($result->outcome)->toBe(SocialLoginOutcome::Created)
        ->and($user)->not->toBeNull()
        ->and($user?->email)->toBe('Newbie@Example.com')
        ->and($user?->name)->toBe('New Person')
        ->and($user?->hasVerifiedEmail())->toBeTrue()
        ->and($user?->panelRole())->toBeNull()
        ->and($user?->socialIdentities()->first()?->only(['provider', 'provider_user_id', 'email']))
        ->toBe(['provider' => 'github', 'provider_user_id' => '42', 'email' => 'Newbie@Example.com']);
});

test('a closed site creates no account from a provider, but known accounts still sign in', function () {
    config(['fortify.features' => array_values(array_diff(config('fortify.features'), [Features::registration()]))]);
    $known = SocialIdentity::factory()->create(['provider' => 'github', 'provider_user_id' => '1']);

    $stranger = app(ResolveSocialUser::class)->handle('github', remoteUser('2', 'new@example.com'));
    $member = app(ResolveSocialUser::class)->handle('github', remoteUser('1', 'x@example.com'));

    expect($stranger->outcome)->toBe(SocialLoginOutcome::RegistrationClosed)
        ->and(User::query()->count())->toBe(1)
        ->and($member->outcome)->toBe(SocialLoginOutcome::LoggedIn)
        ->and($member->user?->is($known->user))->toBeTrue();
});
