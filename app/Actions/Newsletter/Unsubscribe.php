<?php

namespace App\Actions\Newsletter;

use App\Enums\NewsletterStatus;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\NewsletterSubscriber;

class Unsubscribe
{
    /**
     * @param  bool  $sync  False when the provider itself reported it.
     */
    public function handle(NewsletterSubscriber $subscriber, bool $sync = true): void
    {
        // A blocked address stays blocked: an unsubscribe link or the provider
        // must not turn a bounce or a complaint into a plain unsubscribe.
        if (in_array($subscriber->status, [
            NewsletterStatus::Unsubscribed,
            NewsletterStatus::Bounced,
            NewsletterStatus::Complained,
        ], true)) {
            return;
        }

        $subscriber->update(['status' => NewsletterStatus::Unsubscribed, 'unsubscribed_at' => now()]);

        if ($sync) {
            SyncNewsletterSubscriber::dispatch($subscriber->email, false);
        }
    }
}
