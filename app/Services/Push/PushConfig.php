<?php

namespace App\Services\Push;

use App\Models\PushSetting;

/**
 * State of browser push. Read from the database on every call (one primary
 * key lookup), so a key change reaches a running queue worker immediately.
 */
class PushConfig
{
    public function publicKey(): ?string
    {
        $setting = $this->setting();

        return $setting?->isEnabled() ? $setting->public_key : null;
    }

    public function isEnabled(): bool
    {
        return $this->publicKey() !== null;
    }

    /**
     * Hand the stored keys to the webpush package; false while push is off.
     */
    public function apply(): bool
    {
        $setting = $this->setting();

        if (! $setting?->isEnabled()) {
            return false;
        }

        config([
            'webpush.vapid.subject' => 'mailto:'.$setting->contact_email,
            'webpush.vapid.public_key' => $setting->public_key,
            'webpush.vapid.private_key' => $setting->private_key,
        ]);

        return true;
    }

    private function setting(): ?PushSetting
    {
        return PushSetting::query()->find(PushSetting::SINGLETON_ID);
    }
}
