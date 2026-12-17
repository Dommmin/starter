<?php

namespace App\Enums;

use App\Models\User;

/**
 * Providers an account can sign in with (module `social_login`).
 */
enum SocialProvider: string
{
    case Google = 'google';
    case Github = 'github';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Github => 'GitHub',
        };
    }

    /**
     * Both halves of the OAuth app are set in the environment.
     */
    public function isConfigured(): bool
    {
        return filled(config("services.{$this->value}.client_id"))
            && filled(config("services.{$this->value}.client_secret"));
    }

    /**
     * Providers offered on this site: none while the module is off.
     *
     * @return list<self>
     */
    public static function enabled(): array
    {
        if (! Module::SocialLogin->isEnabled()) {
            return [];
        }

        return array_values(array_filter(self::cases(), fn (self $provider): bool => $provider->isConfigured()));
    }

    /**
     * Sign-in and sign-up buttons.
     *
     * @return list<array{provider: string, url: string}>
     */
    public static function buttons(): array
    {
        return array_map(fn (self $provider): array => [
            'provider' => $provider->value,
            'url' => route('social.redirect', $provider->value),
        ], self::enabled());
    }

    /**
     * "Connected accounts" of one user's profile.
     *
     * @return list<array{provider: string, connected: bool, connectUrl: string|null, disconnectUrl: string|null}>
     */
    public static function accountsOf(User $user): array
    {
        $connected = $user->socialIdentities()->pluck('provider')->all();

        return array_map(function (self $provider) use ($connected): array {
            $isConnected = in_array($provider->value, $connected, true);

            return [
                'provider' => $provider->value,
                'connected' => $isConnected,
                'connectUrl' => $isConnected ? null : route('social.redirect', $provider->value),
                'disconnectUrl' => $isConnected ? route('social.unlink', $provider->value) : null,
            ];
        }, self::enabled());
    }
}
