<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AiProvider;
use App\Enums\AuditAction;
use App\Models\AiProviderCredential;
use App\Models\AiSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Save, switch or remove the AI providers of the panel. Each provider keeps
 * its own settings and key; the last one saved is the active one, copied to
 * `ai_settings`. The audit entry records the provider and only the fact that
 * a key changed, never its value.
 */
class UpdateAiSettings
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * Save the provider's settings and make it the active one, unless its
     * required model is still missing. A null key
     * keeps the key stored for this provider only while its address stays the
     * same; otherwise it is dropped (the request requires a new one where the
     * provider needs a key).
     */
    public function update(
        AiProvider $provider,
        #[SensitiveParameter] ?string $apiKey,
        User $actor,
        ?string $model = null,
        ?string $url = null,
        ?string $region = null,
    ): AiSetting {
        return DB::transaction(function () use ($provider, $apiKey, $actor, $model, $url, $region): AiSetting {
            $setting = $this->current();
            $this->keep($setting);

            $credential = AiProviderCredential::query()->where('provider', $provider->value)->lockForUpdate()->first();
            $known = $credential !== null;
            $credential ??= new AiProviderCredential;
            $changes = [];

            // A provider still missing its model is only stored: an active but
            // incomplete one would leave the assistant on the server's own.
            $activates = ! $provider->requiresModel() || filled($model);

            if ($activates && $setting->provider !== $provider) {
                $changes['provider'] = RecordAuditEvent::change($setting->provider?->value, $provider->value);
            }

            $moved = $known && $credential->url !== $url;

            foreach (['model' => $model, 'url' => $url, 'region' => $region] as $field => $value) {
                if ($credential->getAttributeValue($field) !== $value) {
                    $changes[$field] = RecordAuditEvent::change($credential->getAttributeValue($field), $value);
                }

                $credential->setAttribute($field, $value);
            }

            if (filled($apiKey)) {
                $changes['api_key'] = RecordAuditEvent::redacted();
                $credential->api_key = $apiKey;
            } elseif ($moved && filled($credential->api_key)) {
                $changes['api_key'] = RecordAuditEvent::redacted();
                $credential->api_key = null;
            }

            $credential->provider = $provider;
            $credential->updated_by = $actor->id;
            $credential->save();

            if ($activates) {
                $setting->provider = $provider;
                $setting->model = $credential->model;
                $setting->url = $credential->url;
                $setting->region = $credential->region;
                $setting->api_key = $credential->api_key;
                $setting->updated_by = $actor->id;
                $setting->save();
            }

            $this->audit->handle(AuditAction::AiSettingsUpdated, $setting, $actor, $changes);

            return $setting;
        });
    }

    /**
     * Remove one provider's settings and key. Removing the active one brings
     * the environment values back; the other providers stay.
     */
    public function remove(AiProvider $provider, User $actor): void
    {
        DB::transaction(function () use ($provider, $actor): void {
            $setting = $this->current();
            $active = $setting->provider === $provider;
            $deleted = (int) AiProviderCredential::query()->where('provider', $provider->value)->delete();

            if (! $active && $deleted === 0) {
                return;
            }

            if ($active) {
                $setting->provider = null;
                $setting->model = null;
                $setting->url = null;
                $setting->region = null;
                $setting->api_key = null;
                $setting->updated_by = $actor->id;
                $setting->save();
            }

            $this->audit->handle(AuditAction::AiSettingsUpdated, $setting, $actor, [
                ($active ? 'provider' : 'removed_provider') => RecordAuditEvent::change($provider->value, null),
                'api_key' => RecordAuditEvent::redacted(),
            ]);
        });
    }

    /**
     * Copy the active settings to their provider before they are replaced:
     * they may exist only in `ai_settings`.
     */
    private function keep(AiSetting $setting): void
    {
        if ($setting->provider === null) {
            return;
        }

        $copy = AiProviderCredential::fromActive($setting);
        $credential = AiProviderCredential::query()
            ->where('provider', $setting->provider->value)
            ->lockForUpdate()
            ->first() ?? new AiProviderCredential;

        foreach (['provider', 'api_key', 'model', 'url', 'region', 'updated_by'] as $field) {
            $credential->setAttribute($field, $copy->getAttributeValue($field));
        }

        $credential->save();
    }

    /**
     * The singleton row, locked for the transaction; created on first save.
     */
    private function current(): AiSetting
    {
        $setting = AiSetting::query()->lockForUpdate()->find(AiSetting::SINGLETON_ID);

        if ($setting !== null) {
            return $setting;
        }

        $setting = new AiSetting;
        $setting->id = AiSetting::SINGLETON_ID;

        return $setting;
    }
}
