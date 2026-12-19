<?php

namespace App\Services\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Facades\Http;
use RuntimeException;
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

    /**
     * Return a provider-side suppression so the local list can respect it too.
     * A bulk sync must never reactivate an address suppressed by MailerLite.
     */
    public function push(#[SensitiveParameter] string $email, ?NewsletterSubscriber $subscriber, bool $resubscribe): ?NewsletterStatus
    {
        $setting = NewsletterSetting::current();
        $key = $setting->mailerlite_api_key ?: config('newsletter.mailerlite.api_key');

        if (blank($key)) {
            return null;
        }

        $status = match ($subscriber?->status) {
            NewsletterStatus::Active => 'active',
            NewsletterStatus::Bounced => 'bounced',
            NewsletterStatus::Complained => 'junk',
            default => 'unsubscribed',
        };

        $groups = array_values(array_unique(array_filter([
            (string) ($setting->mailerlite_group_id ?: config('newsletter.mailerlite.group_id')),
            (string) config('newsletter.mailerlite.locale_groups.'.($subscriber->locale ?? '')),
        ])));

        $response = Http::withToken((string) $key)
            ->acceptJson()
            ->timeout(10)
            ->connectTimeout(3)
            ->post((string) config('newsletter.mailerlite.url'), [
                'email' => $email,
                'status' => $status,
                ...($status === 'active' ? [
                    'resubscribe' => $resubscribe,
                    ...($groups !== [] ? ['groups' => $groups] : []),
                    ...($subscriber->confirmed_at !== null ? [
                        'opted_in_at' => $subscriber->confirmed_at->toDateTimeString(),
                    ] : []),
                ] : []),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('MailerLite synchronisation failed (HTTP '.$response->status().').');
        }

        return match ($response->json('data.status')) {
            'unsubscribed' => NewsletterStatus::Unsubscribed,
            'bounced' => NewsletterStatus::Bounced,
            'junk' => NewsletterStatus::Complained,
            default => null,
        };
    }
}
