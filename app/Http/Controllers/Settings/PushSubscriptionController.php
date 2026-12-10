<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StorePushSubscriptionRequest;
use App\Models\User;
use App\Services\Push\PushConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Push on this device, for the signed-in account's own subscriptions only.
 */
class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request, PushConfig $push): RedirectResponse
    {
        abort_unless($push->isEnabled(), 404);

        /** @var User $user */
        $user = $request->user();

        $user->updatePushSubscription(
            $request->string('endpoint')->toString(),
            $request->string('public_key')->toString(),
            $request->string('auth_token')->toString(),
            'aes128gcm',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.push.enabled')]);

        return to_route('profile.edit');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        /** @var User $user */
        $user = $request->user();

        $user->deletePushSubscription($request->string('endpoint')->toString());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.push.disabled')]);

        return to_route('profile.edit');
    }
}
