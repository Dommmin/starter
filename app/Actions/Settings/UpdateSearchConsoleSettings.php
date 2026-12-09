<?php

namespace App\Actions\Settings;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\SearchConsoleSetting;
use App\Models\User;
use App\Support\Seo\ServiceAccountKey;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Save or remove the Search Console connection. The audit entry records the
 * property and account, and only the fact that the key changed.
 */
class UpdateSearchConsoleSettings
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * A null key keeps the stored one (the request requires a key when none
     * is stored).
     */
    public function update(string $siteUrl, #[SensitiveParameter] ?ServiceAccountKey $key, User $actor): void
    {
        DB::transaction(function () use ($siteUrl, $key, $actor): void {
            $setting = SearchConsoleSetting::query()->lockForUpdate()->find(SearchConsoleSetting::SINGLETON_ID);

            if ($setting === null) {
                $setting = new SearchConsoleSetting;
                $setting->id = SearchConsoleSetting::SINGLETON_ID;
            }

            $changes = [];

            if (! $setting->exists || $setting->site_url !== $siteUrl) {
                $changes['site_url'] = RecordAuditEvent::change($setting->exists ? $setting->site_url : null, $siteUrl);
            }

            if ($key !== null) {
                $changes['client_email'] = RecordAuditEvent::change($setting->exists ? $setting->client_email : null, $key->clientEmail);
                $changes['private_key'] = RecordAuditEvent::redacted();
                $setting->client_email = $key->clientEmail;
                $setting->private_key = $key->privateKey;
            }

            $setting->site_url = $siteUrl;
            $setting->updated_by = $actor->id;
            $setting->save();

            $this->audit->handle(AuditAction::SearchConsoleUpdated, $setting, $actor, $changes);
        });
    }

    /**
     * Delete the connection together with the key.
     */
    public function clear(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $setting = SearchConsoleSetting::query()->lockForUpdate()->find(SearchConsoleSetting::SINGLETON_ID);

            if ($setting === null) {
                return;
            }

            $this->audit->handle(AuditAction::SearchConsoleUpdated, $setting, $actor, [
                'site_url' => RecordAuditEvent::change($setting->site_url, null),
                'private_key' => RecordAuditEvent::redacted(),
            ]);

            $setting->delete();
        });
    }
}
