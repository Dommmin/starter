<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdatePushSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdatePushSettingsRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Browser push switch of the System page (administrators only, `can`
 * middleware with SiteSettingPolicy and a recent password confirmation).
 */
class PushSettingsController extends Controller
{
    public function update(UpdatePushSettingsRequest $request, UpdatePushSettings $updatePushSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updatePushSettings->update($request->string('contact_email')->toString(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.push.saved')]);

        return to_route('admin.system.index');
    }

    public function destroy(Request $request, UpdatePushSettings $updatePushSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updatePushSettings->clear($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.push.removed')]);

        return to_route('admin.system.index');
    }
}
