<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdateSmsSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\SendTestSmsRequest;
use App\Http\Requests\Admin\Settings\UpdateSmsSettingsRequest;
use App\Models\User;
use App\Services\Sms\SmsNotSent;
use App\Services\Sms\SmsSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * SMS access of the System page (administrators only, `can` middleware with
 * SiteSettingPolicy and a recent password confirmation).
 */
class SmsSettingsController extends Controller
{
    /**
     * Save the sender name and, when given, a new token.
     */
    public function update(UpdateSmsSettingsRequest $request, UpdateSmsSettings $updateSmsSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateSmsSettings->update($request->apiToken(), $request->senderName(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.sms.saved')]);

        return to_route('admin.system.index');
    }

    /**
     * Remove the token and the sender name.
     */
    public function destroy(Request $request, UpdateSmsSettings $updateSmsSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateSmsSettings->clear($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.sms.removed')]);

        return to_route('admin.system.index');
    }

    /**
     * Send one fixed text to check the settings.
     */
    public function test(SendTestSmsRequest $request, SmsSender $sms): RedirectResponse
    {
        try {
            $sms->send($request->string('phone')->toString(), __('admin.sms.testMessage', ['app' => config('app.name')]));
        } catch (SmsNotSent|ConnectionException $exception) {
            Log::warning('Test SMS was not sent.', ['exception' => $exception::class, 'code' => $exception->getCode()]);

            return back()->withErrors(['phone' => __('admin.sms.testFailed', ['code' => $exception->getCode()])]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __($sms->usesProvider() ? 'admin.sms.testSent' : 'admin.sms.testCaptured')]);

        return to_route('admin.system.index');
    }
}
