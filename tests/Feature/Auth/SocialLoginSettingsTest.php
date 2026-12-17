<?php

use App\Models\SocialIdentity;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'modules.social_login' => true,
        'services.github.client_id' => 'id',
        'services.github.client_secret' => 'secret',
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
    ]);
});

test('sign-in and sign-up offer only providers that are configured', function (string $path) {
    $this->get($path)->assertInertia(fn (Assert $page) => $page
        ->where('socialProviders', [['provider' => 'github', 'url' => url('/auth/github')]]));
})->with(['/login', '/register']);

test('no provider is offered while the module is off', function () {
    config(['modules.social_login' => false]);

    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('socialProviders', []));
});

test('the profile lists every configured provider with its connection state', function () {
    config(['services.google.client_id' => 'g', 'services.google.client_secret' => 's']);
    $user = User::factory()->create();
    SocialIdentity::factory()->for($user)->create(['provider' => 'github']);

    $this->actingAs($user)->get('/settings/profile')->assertInertia(fn (Assert $page) => $page
        ->where('socialAccounts', [
            ['provider' => 'google', 'connected' => false, 'connectUrl' => url('/auth/google'), 'disconnectUrl' => null],
            ['provider' => 'github', 'connected' => true, 'connectUrl' => null, 'disconnectUrl' => url('/settings/social/github')],
        ]));
});

test('the profile has no social section while the module is off', function () {
    config(['modules.social_login' => false]);

    $this->actingAs(User::factory()->create())->get('/settings/profile')
        ->assertInertia(fn (Assert $page) => $page->where('socialAccounts', []));
});

test('disconnecting removes only the own identity of that provider', function () {
    $user = User::factory()->create();
    $mine = SocialIdentity::factory()->for($user)->create(['provider' => 'github']);
    $other = SocialIdentity::factory()->create(['provider' => 'github']);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/settings/social/github')
        ->assertRedirect(route('profile.edit'))
        ->assertInertiaFlash('toast.type', 'success');

    expect(SocialIdentity::query()->find($mine->getKey()))->toBeNull()
        ->and(SocialIdentity::query()->find($other->getKey()))->not->toBeNull();
});

test('disconnecting needs a fresh password confirmation and a signed-in account', function () {
    $user = User::factory()->create();
    $identity = SocialIdentity::factory()->for($user)->create(['provider' => 'github']);

    $this->delete('/settings/social/github')->assertRedirect(route('login'));
    $this->actingAs($user)->delete('/settings/social/github')->assertRedirect(route('password.confirm'));

    expect(SocialIdentity::query()->find($identity->getKey()))->not->toBeNull();
});

test('disconnecting is not available for other providers or while the module is off', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/settings/social/facebook')->assertNotFound();

    config(['modules.social_login' => false]);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
        ->delete('/settings/social/github')->assertNotFound();
});
