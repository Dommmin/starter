<?php

namespace App\Http\Controllers\Newsletter;

use App\Actions\Newsletter\Subscribe;
use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Newsletter\StoreNewsletterSubscriptionRequest;
use App\Services\Localization\LocalizationManager;
use App\Services\Newsletter\NewsletterSignup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Public newsletter sign-up (throttled, honeypot). The success answer never
 * reveals whether the address was already known or the request was spam.
 */
class NewsletterSubscriptionController extends Controller
{
    public function store(
        StoreNewsletterSubscriptionRequest $request,
        NewsletterSignup $signup,
        Subscribe $subscribe,
        LocalizationManager $localization,
    ): RedirectResponse {
        abort_unless(NewsletterSignup::isOffered(), 404);

        $email = $request->string('newsletter_email')->trim()->toString();

        if (blank($request->input('website')) && $request->turnstilePassed()) {
            if (Module::Newsletter->isEnabled()) {
                $subscribe->handle($email, $localization->getCurrentLocale($request), 'footer');
            } elseif (! $signup->subscribe($email)) {
                throw ValidationException::withMessages(['newsletter_email' => __('public.newsletter.unavailable')]);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.newsletter.success')]);

        return back();
    }
}
