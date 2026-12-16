<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\SmsSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Save or remove the SMSAPI access of the System page. The audit entry
 * records the sender name and only the fact that the token changed, never its
 * value.
 */
class UpdateSmsSettings
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * A null token keeps the stored one (the request requires a new one when
     * none is stored).
     */
    public function update(#[SensitiveParameter] ?string $apiToken, ?string $senderName, User $actor): SmsSetting
    {
        return DB::transaction(function () use ($apiToken, $senderName, $actor): SmsSetting {
            $setting = SmsSetting::query()->lockForUpdate()->find(SmsSetting::SINGLETON_ID);

            if ($setting === null) {
                $setting = new SmsSetting;
                $setting->id = SmsSetting::SINGLETON_ID;
            }

            $changes = [];

            if ($setting->sender_name !== $senderName) {
                $changes['sender_name'] = RecordAuditEvent::change($setting->sender_name, $senderName);
            }

            if (filled($apiToken)) {
                $changes['api_token'] = RecordAuditEvent::redacted();
                $setting->api_token = $apiToken;
            }

            $setting->sender_name = $senderName;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::SmsSettingsUpdated, $setting, $actor, $changes);

            return $setting;
        });
    }

    /**
     * Remove the token and the sender name.
     */
    public function clear(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $setting = SmsSetting::query()->lockForUpdate()->find(SmsSetting::SINGLETON_ID);

            if ($setting === null || ($setting->api_token === null && $setting->sender_name === null)) {
                return;
            }

            $changes = [
                'sender_name' => RecordAuditEvent::change($setting->sender_name, null),
                'api_token' => RecordAuditEvent::redacted(),
            ];

            $setting->api_token = null;
            $setting->sender_name = null;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::SmsSettingsUpdated, $setting, $actor, $changes);
        });
    }
}
