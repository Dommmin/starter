<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\PushSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\PushSubscription;

/**
 * Switch browser push on or off from the System page. The first save
 * generates the VAPID pair; later saves change only the contact address, so
 * existing devices keep working. Switching off removes the keys and every
 * subscription, because a subscription is bound to its key. The audit entry
 * never contains the private key.
 */
class UpdatePushSettings
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    public function update(string $contactEmail, User $actor): void
    {
        DB::transaction(function () use ($contactEmail, $actor): void {
            $setting = PushSetting::query()->lockForUpdate()->find(PushSetting::SINGLETON_ID);

            if ($setting === null) {
                $setting = new PushSetting;
                $setting->id = PushSetting::SINGLETON_ID;
            }

            $changes = [];

            if (! $setting->isEnabled()) {
                $keys = VAPID::createVapidKeys();
                $setting->public_key = $keys['publicKey'];
                $setting->private_key = $keys['privateKey'];
                $changes['private_key'] = RecordAuditEvent::redacted();
                PushSubscription::query()->delete();
            }

            if ($setting->contact_email !== $contactEmail) {
                $changes['contact_email'] = RecordAuditEvent::redacted();
            }

            $setting->contact_email = $contactEmail;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::PushSettingsUpdated, $setting, $actor, $changes);
        });
    }

    public function clear(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $setting = PushSetting::query()->lockForUpdate()->find(PushSetting::SINGLETON_ID);

            if ($setting === null || ! $setting->isEnabled()) {
                return;
            }

            $setting->public_key = null;
            $setting->private_key = null;
            $setting->updated_by = $actor->id;
            $setting->save();
            PushSubscription::query()->delete();

            $this->audit->handle(AuditAction::PushSettingsUpdated, $setting, $actor, [
                'private_key' => RecordAuditEvent::redacted(),
            ]);
        });
    }
}
