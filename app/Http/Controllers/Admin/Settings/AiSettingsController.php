<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\Settings\UpdateAiSettings;
use App\Data\Admin\System\AiModelListData;
use App\Data\Admin\System\AiProviderOptionData;
use App\Data\Admin\System\AiSettingsData;
use App\Enums\AiProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Settings\UpdateAiSettingsRequest;
use App\Models\AiProviderCredential;
use App\Models\AiSetting;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Assistant\AiCredentials;
use App\Support\Assistant\ProviderModels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * AI providers and API keys of the AI page (administrators only, `can`
 * middleware with SiteSettingPolicy and a recent password confirmation).
 */
class AiSettingsController extends Controller
{
    /**
     * The AI page: the providers, what is saved for each and the active one.
     */
    public function index(Request $request, AiCredentials $aiCredentials, ProviderModels $providerModels): Response
    {
        $setting = AiSetting::query()->find(AiSetting::SINGLETON_ID);
        $saved = AiProviderCredential::byProvider($setting);
        $canUpdate = $request->user()?->can('update', SiteSetting::class) ?? false;

        return Inertia::render('admin/assistant/settings', [
            'ai' => new AiSettingsData(
                provider: $setting?->provider,
                model: $setting?->model,
                url: $setting?->url,
                region: $setting?->region,
                hasPanelKey: filled($setting?->api_key),
                hasPanelSettings: $setting?->isConfigured() ?? false,
                environmentConfigured: $aiCredentials->environmentConfigured(),
                assistantEnabled: config('assistant.enabled') === true,
                providers: array_map(
                    fn (AiProvider $provider): AiProviderOptionData => AiProviderOptionData::fromProvider(
                        $provider,
                        $saved[$provider->value] ?? null,
                        $providerModels->canList($provider, $saved[$provider->value] ?? null),
                    ),
                    AiProvider::cases(),
                ),
                canUpdate: $canUpdate,
            ),
            // A model list loads only when the form asks for it, so no provider
            // is called just by opening the page. Only the form needs it, and
            // asking uses the stored key, so a read-only page never asks.
            'providerModels' => Inertia::optional(function () use ($request, $providerModels, $canUpdate): ?AiModelListData {
                if (! $canUpdate) {
                    return null;
                }

                $provider = AiProvider::tryFrom($request->string('provider')->toString());

                return $provider === null ? null : new AiModelListData($provider, $providerModels->options($provider));
            }),
        ]);
    }

    /**
     * Save the provider and, when given, a new API key; it becomes active.
     */
    public function update(UpdateAiSettingsRequest $request, UpdateAiSettings $updateAiSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $setting = $updateAiSettings->update(
            $request->provider(),
            $request->apiKey(),
            $user,
            model: $request->modelName(),
            url: $request->url(),
            region: $request->region(),
        );

        $message = $setting->provider === $request->provider() ? 'admin.ai.saved' : 'admin.ai.savedNotActive';
        Inertia::flash('toast', ['type' => 'success', 'message' => __($message)]);

        return to_route('admin.assistant.settings');
    }

    /**
     * Remove one provider's settings and key. Removing the active one brings
     * the environment values back.
     */
    public function destroy(Request $request, AiProvider $provider, UpdateAiSettings $updateAiSettings): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateAiSettings->remove($provider, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.ai.removed')]);

        return to_route('admin.assistant.settings');
    }
}
