<?php

namespace Database\Seeders;

use App\Enums\Module;
use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Database\Seeder;

class NewsletterSeeder extends Seeder
{
    /** Create sample subscribers only on the dedicated read-only demo. */
    public function run(): void
    {
        if (! config('demo.enabled') || ! Module::Newsletter->isEnabled()) {
            return;
        }

        $statuses = [
            ...array_fill(0, 10, NewsletterStatus::Active),
            ...array_fill(0, 3, NewsletterStatus::Pending),
            ...array_fill(0, 3, NewsletterStatus::Unsubscribed),
            NewsletterStatus::Bounced,
            NewsletterStatus::Complained,
        ];

        $locales = ['pl', 'en', 'de'];

        foreach ($statuses as $index => $status) {
            $consentedAt = now()->subDays($index + 1);

            NewsletterSubscriber::query()->firstOrCreate([
                'email' => sprintf('newsletter-demo-%02d@example.test', $index + 1),
            ], [
                'locale' => $locales[$index % count($locales)],
                'status' => $status,
                'source' => 'demo',
                'consented_at' => $consentedAt,
                'confirmed_at' => $status === NewsletterStatus::Pending ? null : $consentedAt,
                'unsubscribed_at' => in_array($status, [
                    NewsletterStatus::Unsubscribed,
                    NewsletterStatus::Bounced,
                    NewsletterStatus::Complained,
                ], true) ? now() : null,
            ]);
        }
    }
}
