<?php

use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;

test('the social login module is off unless a deployment turns it on', function () {
    expect(config('modules.social_login'))->toBeFalse();
});

test('Google and GitHub send the provider back to the same callback addresses the blog already uses', function (string $provider, string $driver) {
    config([
        "services.{$provider}.client_id" => 'test-id',
        "services.{$provider}.client_secret" => 'test-secret',
        "services.{$provider}.redirect" => config('app.url')."/auth/{$provider}/callback",
    ]);

    $resolved = Socialite::driver($provider);
    // Stateless only so that the test needs no session; the flow itself keeps `state`.
    $target = urldecode($resolved->stateless()->redirect()->getTargetUrl());

    expect($resolved)->toBeInstanceOf($driver)
        ->and($target)->toContain('redirect_uri='.config('app.url')."/auth/{$provider}/callback");
})->with([
    'google' => ['google', GoogleProvider::class],
    'github' => ['github', GithubProvider::class],
]);

test('the default callback address of each provider is unprefixed by locale', function (string $provider) {
    expect(config("services.{$provider}.redirect"))->toBe(config('app.url')."/auth/{$provider}/callback");
})->with(['google', 'github']);

test('GitHub asks for the e-mail scope, so the address it reports is the verified primary one', function () {
    expect(config('services.github.scopes'))->toContain('user:email');
});
