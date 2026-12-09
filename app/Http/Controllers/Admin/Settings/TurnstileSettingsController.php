<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdateTurnstileSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateTurnstileSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Cloudflare Turnstile keys of the System page (administrators only, `can`
 * middleware with SiteSettingPolicy and a recent password confirmation).
 */
class TurnstileSettingsController extends Controller
{
    /**
     * Save the site key and, when given, a new secret key.
     */
    public function update(UpdateTurnstileSettingsRequest $request, UpdateTurnstileSettings $updateTurnstileSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateTurnstileSettings->update($request->siteKey(), $request->secretKey(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.turnstile.saved')]);

        return to_route('admin.system.index');
    }

    /**
     * Remove both keys; Turnstile is off again.
     */
    public function destroy(Request $request, UpdateTurnstileSettings $updateTurnstileSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateTurnstileSettings->clear($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.turnstile.removed')]);

        return to_route('admin.system.index');
    }
}
