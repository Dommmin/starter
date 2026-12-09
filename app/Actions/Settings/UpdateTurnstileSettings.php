<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\TurnstileSetting;
use App\Models\User;
use App\Services\Turnstile\TurnstileVerifier;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Save or remove the Cloudflare Turnstile keys of the System page. The
 * audit entry records the site key and only the fact that the secret
 * changed, never its value.
 */
class UpdateTurnstileSettings
{
    public function __construct(
        private readonly RecordAuditEvent $audit,
        private readonly TurnstileVerifier $verifier,
    ) {}

    /**
     * Save the keys. A null secret keeps the stored one (the request
     * requires a new one when none is stored).
     */
    public function update(string $siteKey, #[SensitiveParameter] ?string $secretKey, User $actor): TurnstileSetting
    {
        $saved = DB::transaction(function () use ($siteKey, $secretKey, $actor): TurnstileSetting {
            $setting = $this->current();
            $changes = [];

            if ($setting->site_key !== $siteKey) {
                $changes['site_key'] = RecordAuditEvent::change($setting->site_key, $siteKey);
            }

            if (filled($secretKey)) {
                $changes['secret_key'] = RecordAuditEvent::redacted();
                $setting->secret_key = $secretKey;
            }

            $setting->site_key = $siteKey;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::TurnstileSettingsUpdated, $setting, $actor, $changes);

            return $setting;
        });

        // After the commit: forgetting inside the transaction would let a
        // concurrent request cache the old keys again before they change.
        $this->verifier->forget();

        return $saved;
    }

    /**
     * Remove both keys: Turnstile is off again.
     */
    public function clear(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $setting = TurnstileSetting::query()->lockForUpdate()->find(TurnstileSetting::SINGLETON_ID);

            if ($setting === null || ($setting->site_key === null && $setting->secret_key === null)) {
                return;
            }

            $changes = [
                'site_key' => RecordAuditEvent::change($setting->site_key, null),
                'secret_key' => RecordAuditEvent::redacted(),
            ];

            $setting->site_key = null;
            $setting->secret_key = null;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::TurnstileSettingsUpdated, $setting, $actor, $changes);
        });

        $this->verifier->forget();
    }

    /**
     * The singleton row, locked for the transaction; created on first save.
     */
    private function current(): TurnstileSetting
    {
        $setting = TurnstileSetting::query()->lockForUpdate()->find(TurnstileSetting::SINGLETON_ID);

        if ($setting !== null) {
            return $setting;
        }

        $setting = new TurnstileSetting;
        $setting->id = TurnstileSetting::SINGLETON_ID;

        return $setting;
    }
}
