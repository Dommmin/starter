<?php

namespace App\Support\Assistant;

use App\Enums\AiProvider;
use App\Models\AiSetting;
use Laravel\Ai\AiManager;

/**
 * Applies the AI provider and key set in the panel on top of the
 * environment configuration: the panel wins, the AI_PROVIDER and provider
 * key environment values are the fallback. Singleton; each apply first
 * reverts its previous override, so a long-running queue worker picks up a
 * changed or removed panel key on the next job.
 */
class AiCredentials
{
    /**
     * Config values replaced by the last override, to restore them.
     *
     * @var array{default: mixed, provider: string, config: mixed}|null
     */
    private ?array $replaced = null;

    /** Address of the applied panel provider, when the panel sets one. */
    private ?string $panelEndpoint = null;

    public function __construct(private readonly AiManager $manager) {}

    /**
     * Read the panel settings and point `ai.default` and the provider key at
     * them; without them the environment values stay in force.
     */
    public function apply(): void
    {
        $this->revert();

        $setting = AiSetting::query()->find(AiSetting::SINGLETON_ID);

        if ($setting === null || ! $setting->isConfigured() || $setting->provider === null) {
            return;
        }

        $provider = $setting->provider->value;
        $original = config("ai.providers.{$provider}");

        $this->replaced = [
            'default' => config('ai.default'),
            'provider' => $provider,
            'config' => $original,
        ];

        config([
            'ai.default' => $provider,
            "ai.providers.{$provider}" => $this->panelConfig($setting, $setting->provider, is_array($original) ? $original : []),
        ]);
        $this->panelEndpoint = $setting->url;
        $this->manager->forgetInstance($provider);
    }

    /**
     * Whether the default provider can be called: the panel settings are
     * complete, or the environment gives its key.
     */
    public function isUsable(): bool
    {
        if ($this->replaced !== null) {
            return true;
        }

        $provider = config('ai.default');

        return is_string($provider) && filled(config("ai.providers.{$provider}.key"));
    }

    public function panelEndpoint(): ?string
    {
        return $this->panelEndpoint;
    }

    /**
     * Whether the environment alone configures a provider key (shown on the
     * System page as the fallback).
     */
    public function environmentConfigured(): bool
    {
        $this->revert();
        $provider = config('ai.default');

        return is_string($provider) && filled(config("ai.providers.{$provider}.key"));
    }

    /**
     * Restore the config values replaced by the last override.
     */
    private function revert(): void
    {
        if ($this->replaced === null) {
            return;
        }

        config([
            'ai.default' => $this->replaced['default'],
            "ai.providers.{$this->replaced['provider']}" => $this->replaced['config'],
        ]);
        $this->manager->forgetInstance($this->replaced['provider']);

        $this->replaced = null;
        $this->panelEndpoint = null;
    }

    /**
     * The provider config of `config/ai.php` with the panel settings on top.
     * The key always comes from the panel, even when empty, so a server key
     * never reaches an address chosen there.
     *
     * @param  array<array-key, mixed>  $config
     * @return array<array-key, mixed>
     */
    private function panelConfig(AiSetting $setting, AiProvider $provider, array $config): array
    {
        $config['driver'] ??= $provider->value;
        $config['key'] = $setting->api_key ?? '';

        if ($provider->usesUrl()) {
            $config['url'] = $setting->url;
        }

        if ($provider->usesRegion()) {
            $config['region'] = $setting->region;
        }

        if (filled($setting->model)) {
            if ($provider === AiProvider::Azure) {
                $config['deployment'] = $setting->model;
            } else {
                data_set($config, 'models.text.default', $setting->model);
                data_set($config, 'models.text.cheapest', $setting->model);
                data_set($config, 'models.text.smartest', $setting->model);
            }
        }

        return $config;
    }
}
