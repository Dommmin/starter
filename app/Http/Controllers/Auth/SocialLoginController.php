<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResolveSocialUser;
use App\Enums\SocialLoginOutcome;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;
use Throwable;

class SocialLoginController extends Controller
{
    public function redirect(Request $request, string $provider): ProviderRedirect|RedirectResponse
    {
        // Linking a provider gives a lasting way in, so a signed-in account
        // confirms its password first (then comes back here).
        if ($request->user() !== null && ! $this->passwordRecentlyConfirmed($request)) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect()->route('password.confirm');
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * The provider sends the visitor back here. Any failure returns to the
     * sign-in page (or the profile of a signed-in account) with a message,
     * never to an error page.
     */
    public function callback(Request $request, string $provider, ResolveSocialUser $resolve): RedirectResponse
    {
        $authenticated = $request->user();
        $back = $authenticated === null ? route('login') : route('profile.edit');

        // The same gate again here: the callback can be reached without the start route.
        if ($authenticated !== null && ! $this->passwordRecentlyConfirmed($request)) {
            return $this->back($back, 'error', __('auth.social.confirmPassword'));
        }

        if ($request->filled('error')) {
            return $this->back($back, 'error', __('auth.social.cancelled'));
        }

        try {
            $remote = Socialite::driver($provider)->user();
            $result = $resolve->handle($provider, $remote, $authenticated);
        } catch (Throwable $exception) {
            if (! $exception instanceof InvalidStateException) {
                report($exception);
            }

            return $this->back($back, 'error', __('auth.social.failed', ['provider' => $this->label($provider)]));
        }

        return match ($result->outcome) {
            SocialLoginOutcome::LoggedIn => $this->signIn($request, $result->user),
            SocialLoginOutcome::Created => $this->register($request, $result->user),
            SocialLoginOutcome::Linked => $this->back(route('profile.edit'), 'success', __('auth.social.linked', ['provider' => $this->label($provider)])),
            SocialLoginOutcome::NeedsPasswordLogin => $this->back($back, 'error', __('auth.social.passwordRequired', ['provider' => $this->label($provider)])),
            SocialLoginOutcome::RegistrationClosed => $this->back($back, 'error', __('auth.social.registrationClosed')),
            SocialLoginOutcome::Rejected => $this->back($back, 'error', __('auth.social.rejected', ['provider' => $this->label($provider)])),
        };
    }

    /**
     * Removes the signed-in account's own identity for one provider. The
     * account keeps its password (or can set one through "forgot password").
     */
    public function unlink(Request $request, string $provider): RedirectResponse
    {
        $request->user()->socialIdentities()->where('provider', $provider)->delete();

        return $this->back(route('profile.edit'), 'success', __('auth.social.unlinked', ['provider' => $this->label($provider)]));
    }

    private function register(Request $request, ?User $user): RedirectResponse
    {
        abort_if($user === null, 500);
        event(new Registered($user));

        return $this->signIn($request, $user);
    }

    /**
     * Same gate as the password form: an account with two-factor
     * authentication still has to pass the challenge.
     */
    private function signIn(Request $request, ?User $user): RedirectResponse
    {
        abort_if($user === null, 500);

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::guard(config('fortify.guard'))->login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    private function back(string $url, string $type, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $type, 'message' => $message]);

        return redirect($url);
    }

    /**
     * Same window as the `password.confirm` middleware.
     */
    private function passwordRecentlyConfirmed(Request $request): bool
    {
        $confirmedAt = (int) $request->session()->get('auth.password_confirmed_at', 0);

        return time() - $confirmedAt <= (int) config('auth.password_timeout', 10800);
    }

    private function label(string $provider): string
    {
        return $provider === 'github' ? 'GitHub' : 'Google';
    }
}
