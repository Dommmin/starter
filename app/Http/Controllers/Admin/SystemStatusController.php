<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Settings\BuildSiteLaunchChecklist;
use App\Data\Admin\System\PushSettingsData;
use App\Data\Admin\System\SmsSettingsData;
use App\Data\Admin\System\TurnstileSettingsData;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PushSetting;
use App\Models\SiteSetting;
use App\Models\SmsSetting;
use App\Models\TurnstileSetting;
use App\Models\User;
use App\Services\Sms\SmsSender;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use NotificationChannels\WebPush\PushSubscription;

class SystemStatusController extends Controller
{
    /**
     * Technical status: runtime, security policy and
     * platform modules (moved off the dashboard, which every panel user sees)
     * and the Turnstile, push and SMS settings (the keys themselves
     * are never sent). Read-only without the right to change the settings.
     */
    public function index(Request $request, BuildSiteLaunchChecklist $launchChecklist, SmsSender $smsSender): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canUpdate = $user->can('update', SiteSetting::class);
        $turnstile = TurnstileSetting::query()->find(TurnstileSetting::SINGLETON_ID);

        $pushSetting = PushSetting::query()->find(PushSetting::SINGLETON_ID);

        $sms = SmsSetting::query()->find(SmsSetting::SINGLETON_ID);

        return Inertia::render('admin/system', [
            'system' => [
                'appName' => (string) config('app.name'),
                'environment' => app()->environment(),
                'debugMode' => (bool) config('app.debug'),
                'phpVersion' => PHP_VERSION,
                'laravelVersion' => app()->version(),
                'databaseDriver' => (string) config('database.default'),
                'cacheDriver' => (string) config('cache.default'),
                'queueDriver' => (string) config('queue.default'),
            ],
            'security' => [
                'requireTwoFactorForAdmin' => (bool) config('fortify.require_two_factor_for_admin'),
                'sessionLifetime' => (int) config('session.lifetime'),
                'httpsEnabled' => $request->isSecure(),
            ],
            'modules' => [
                ['key' => 'identity', 'status' => 'active'],
                ['key' => 'content', 'status' => 'active'],
                ['key' => 'media', 'status' => 'active'],
                ['key' => 'audit', 'status' => 'ready'],
            ],
            'adminSettings' => [
                'defaultAdminLocale' => (string) config('localization.admin_default', 'en'),
            ],
            'canExportContent' => $user->can('exportContent', SiteSetting::class),
            'canViewPages' => $user->can('viewAny', Page::class),
            'launch' => $launchChecklist->handle($user),
            'push' => new PushSettingsData(
                enabled: $pushSetting?->isEnabled() ?? false,
                contactEmail: $pushSetting?->contact_email,
                devices: PushSubscription::query()->count(),
                canUpdate: $canUpdate,
            ),
            'turnstile' => new TurnstileSettingsData(
                siteKey: $turnstile?->site_key,
                hasSecret: filled($turnstile?->secret_key),
                enabled: $turnstile?->isEnabled() ?? false,
                canUpdate: $canUpdate,
            ),
            'sms' => new SmsSettingsData(
                senderName: $sms?->sender_name,
                hasToken: filled($sms?->api_token),
                live: $smsSender->usesProvider(),
                canUpdate: $canUpdate,
            ),
        ]);
    }
}
