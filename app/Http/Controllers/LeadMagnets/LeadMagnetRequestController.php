<?php

namespace App\Http\Controllers\LeadMagnets;

use App\Actions\LeadMagnets\RequestLeadMagnet;
use App\Http\Controllers\Controller;
use App\Http\Requests\LeadMagnets\StoreLeadMagnetRequest;
use App\Models\LeadMagnet;
use App\Services\Localization\LocalizationManager;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * A reader asks for a material (throttled, honeypot). The success answer never
 * reveals whether the address was already known or the request was spam.
 */
class LeadMagnetRequestController extends Controller
{
    public function store(StoreLeadMagnetRequest $request, RequestLeadMagnet $ask, LocalizationManager $localization): RedirectResponse
    {
        if (blank($request->input('website')) && $request->turnstilePassed()) {
            $ask->handle(
                LeadMagnet::query()->where('slug', $request->string('magnet')->toString())->firstOrFail(),
                $request->string('newsletter_email')->trim()->toString(),
                $localization->getCurrentLocale($request),
                $request->string('source')->toString(),
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('public.newsletter.success')]);

        return back();
    }
}
