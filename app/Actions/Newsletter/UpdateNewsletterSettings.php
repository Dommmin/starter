<?php

namespace App\Actions\Newsletter;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\NewsletterSetting;
use App\Models\User;
use BackedEnum;
use Illuminate\Support\Facades\DB;

class UpdateNewsletterSettings
{
    private const array SECRETS = ['mailerlite_api_key', 'mailerlite_webhook_secret', 'ses_smtp_username', 'ses_smtp_password'];

    private const array PLAIN = [
        'mailerlite_group_id',
        'lead_magnet_media_id',
        'delivery',
        'ses_region',
        'ses_configuration_set',
        'ses_sns_topic_arn',
        'ses_rate_per_second',
        'from_name',
        'from_address',
    ];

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

            foreach (self::PLAIN as $field) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $value = match ($field) {
                    'lead_magnet_media_id', 'ses_rate_per_second' => $data[$field] === null ? null : (int) $data[$field],
                    default => $data[$field],
                };

                // The column has a default and never holds null.
                if ($field === 'ses_rate_per_second' && $value === null) {
                    continue;
                }

                $old = $setting->getAttributeValue($field);
                $old = $old instanceof BackedEnum ? $old->value : $old;

                if ($old !== $value) {
                    $changes[$field] = RecordAuditEvent::change($old, $value);
                    $setting->setAttribute($field, $value);
                }
            }

            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::NewsletterSettingsUpdated, $setting, $actor, $changes);
        });
    }
}
