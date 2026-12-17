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
    public function redirect(string $provider): ProviderRedirect
    {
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

    private function label(string $provider): string
    {
        return $provider === 'github' ? 'GitHub' : 'Google';
    }
}
