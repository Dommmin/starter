<?php

namespace App\Actions\Newsletter;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\NewsletterSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateNewsletterSettings
{
    private const array SECRETS = ['mailerlite_api_key', 'mailerlite_webhook_secret'];

    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * The audit entry records that a secret changed, never its value.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, User $actor): void
    {
        DB::transaction(function () use ($data, $actor): void {
            $setting = NewsletterSetting::query()->lockForUpdate()->find(NewsletterSetting::SINGLETON_ID)
                ?? NewsletterSetting::current();
            $changes = [];

            foreach (self::SECRETS as $field) {
                if (filled($data[$field] ?? null)) {
                    $setting->setAttribute($field, $data[$field]);
                    $changes[$field] = RecordAuditEvent::redacted();
                }
            }

            foreach (['mailerlite_group_id', 'lead_magnet_media_id'] as $field) {
                $value = $data[$field] ?? null;
                $value = $field === 'lead_magnet_media_id' && $value !== null ? (int) $value : $value;

                if ($setting->getAttributeValue($field) !== $value) {
                    $changes[$field] = RecordAuditEvent::change($setting->getAttributeValue($field), $value);
                    $setting->setAttribute($field, $value);
                }
            }

            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::NewsletterSettingsUpdated, $setting, $actor, $changes);
        });
    }
}
