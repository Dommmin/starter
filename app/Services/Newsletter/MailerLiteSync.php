<?php

namespace App\Services\Newsletter;

use App\Models\NewsletterSetting;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;

/**
 * Optional copy of the list in MailerLite. A key set in the panel wins over
 * the environment.
 */
class MailerLiteSync
{
    public function apiKey(): ?string
    {
        return NewsletterSetting::current()->mailerlite_api_key ?: config('newsletter.mailerlite.api_key');
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey());
    }

    public function push(#[SensitiveParameter] string $email, bool $subscribed): void
    {
        $setting = NewsletterSetting::current();
        $key = $this->apiKey();

        if (blank($key)) {
            return;
        }

        $group = $setting->mailerlite_group_id ?: config('newsletter.mailerlite.group_id');

        Http::withToken((string) $key)
            ->acceptJson()
            ->timeout(10)
            ->connectTimeout(3)
            ->post((string) config('newsletter.mailerlite.url'), $subscribed
                ? [
                    'email' => $email,
                    'status' => 'active',
                    // The reader has just confirmed from their own mailbox.
                    'resubscribe' => true,
                    ...(filled($group) ? ['groups' => [(string) $group]] : []),
                ]
                : ['email' => $email, 'status' => 'unsubscribed'])
            ->throw();
    }
}
