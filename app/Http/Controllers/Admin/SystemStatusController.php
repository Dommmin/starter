<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Settings\BuildSiteLaunchChecklist;
use App\Data\Admin\System\AiProviderOptionData;
use App\Data\Admin\System\AiSettingsData;
use App\Data\Admin\System\PushSettingsData;
use App\Data\Admin\System\SmsSettingsData;
use App\Data\Admin\System\TurnstileSettingsData;
use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Models\AiSetting;
use App\Models\PushSetting;
use App\Models\SmsSetting;
use App\Models\TurnstileSetting;
use App\Models\User;
use App\Services\Sms\SmsSender;
use App\Support\Assistant\AiCredentials;
use App\Support\Assistant\OpenRouterModels;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use NotificationChannels\WebPush\PushSubscription;

class SystemStatusController extends Controller
{
    /**
     * Technical status for administrators: runtime, security policy and
     * platform modules (moved off the dashboard, which every panel user sees)
     * and the AI provider, Turnstile and SMS settings (the keys themselves are never sent).
     */
    public function index(Request $request, BuildSiteLaunchChecklist $launchChecklist, AiCredentials $aiCredentials, SmsSender $smsSender, OpenRouterModels $openRouterModels): Response
    {
        /** @var User $user */
        $user = $request->user();
        $aiSetting = AiSetting::query()->find(AiSetting::SINGLETON_ID);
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
            'launch' => $launchChecklist->handle($user),
            'ai' => new AiSettingsData(
                provider: $aiSetting?->provider,
                model: $aiSetting?->model,
                url: $aiSetting?->url,
                region: $aiSetting?->region,
                hasPanelKey: filled($aiSetting?->api_key),
                hasPanelSettings: $aiSetting?->isConfigured() ?? false,
                environmentConfigured: $aiCredentials->environmentConfigured(),
                assistantEnabled: config('assistant.enabled') === true,
                providers: array_map(AiProviderOptionData::fromProvider(...), AiProvider::cases()),
            ),
            // The OpenRouter model list loads only when the panel asks for it
            // (provider OpenRouter chosen), so other sites never call OpenRouter.
            'openRouterModels' => Inertia::optional(fn (): array => $openRouterModels->options()),
            'push' => new PushSettingsData(
                enabled: $pushSetting?->isEnabled() ?? false,
                contactEmail: $pushSetting?->contact_email,
                devices: PushSubscription::query()->count(),
            ),
            'turnstile' => new TurnstileSettingsData(
                siteKey: $turnstile?->site_key,
                hasSecret: filled($turnstile?->secret_key),
                enabled: $turnstile?->isEnabled() ?? false,
            ),
            'sms' => new SmsSettingsData(
                senderName: $sms?->sender_name,
                hasToken: filled($sms?->api_token),
                live: $smsSender->usesProvider(),
            ),
        ]);
    }
}
