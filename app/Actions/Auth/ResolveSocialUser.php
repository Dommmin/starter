<?php

namespace App\Actions\Auth;

use App\Enums\SocialLoginOutcome;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Decides what a provider account (Google, GitHub) may do here. An account is
 * never matched by e-mail address alone: a person whose address already has an
 * account signs in with the password first, then links the provider.
 */
class ResolveSocialUser
{
    public function __construct(private readonly LocalizationConfig $localization) {}

    public function handle(string $provider, SocialiteUser $remote, ?User $authenticated = null): SocialLoginResult
    {
        $remoteId = (string) $remote->getId();
        $identity = SocialIdentity::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $remoteId)
            ->first();

        if ($identity !== null) {
            if ($authenticated === null) {
                return new SocialLoginResult(SocialLoginOutcome::LoggedIn, $identity->user);
            }

            return $identity->user_id === $authenticated->id
                ? new SocialLoginResult(SocialLoginOutcome::Linked, $authenticated)
                : new SocialLoginResult(SocialLoginOutcome::Rejected);
        }

        $email = $this->verifiedEmail($provider, $remote);

        if ($authenticated !== null) {
            if ($authenticated->socialIdentities()->where('provider', $provider)->exists()) {
                return new SocialLoginResult(SocialLoginOutcome::Rejected);
            }

            $this->link($authenticated, $provider, $remoteId, $email);

            return new SocialLoginResult(SocialLoginOutcome::Linked, $authenticated);
        }

        if ($email === null) {
            return new SocialLoginResult(SocialLoginOutcome::Rejected);
        }

        if (User::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->exists()) {
            return new SocialLoginResult(SocialLoginOutcome::NeedsPasswordLogin);
        }

        // A closed site (APP_REGISTRATION_ENABLED=false) takes in nobody new this way either.
        if (! Features::enabled(Features::registration())) {
            return new SocialLoginResult(SocialLoginOutcome::RegistrationClosed);
        }

        $user = DB::transaction(function () use ($provider, $remote, $remoteId, $email): User {
            $user = User::create([
                'name' => $this->name($remote, $email),
                'email' => $email,
                // Nobody knows it: the person can set one through "forgot password".
                'password' => Str::random(64),
                'admin_locale' => $this->adminLocale(),
            ]);
            $user->markEmailAsVerified();
            $this->link($user, $provider, $remoteId, $email);

            return $user;
        });

        return new SocialLoginResult(SocialLoginOutcome::Created, $user);
    }

    private function link(User $user, string $provider, string $remoteId, ?string $email): void
    {
        $user->socialIdentities()->create([
            'provider' => $provider,
            'provider_user_id' => $remoteId,
            'email' => $email,
        ]);
    }

    /**
     * The address only when the provider vouches for it. Google says so in
     * `email_verified`. GitHub returns the primary verified address when the
     * `user:email` scope is requested; without that scope the address would be
     * the public profile one, which GitHub does not verify.
     */
    private function verifiedEmail(string $provider, SocialiteUser $remote): ?string
    {
        $email = $remote->getEmail();

        if (! is_string($email) || $email === '') {
            return null;
        }

        $vouched = match ($provider) {
            'google' => filter_var($remote->user['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'github' => in_array('user:email', (array) config('services.github.scopes', []), true),
            default => false,
        };

        return $vouched ? $email : null;
    }

    private function name(SocialiteUser $remote, string $email): string
    {
        $name = trim((string) ($remote->getName() ?? $remote->getNickname() ?? ''));

        return $name !== '' ? $name : Str::before($email, '@');
    }

    private function adminLocale(): string
    {
        $active = app()->getLocale();

        return $this->localization->isAdminLocale($active) ? $active : $this->localization->getAdminDefault();
    }
}
