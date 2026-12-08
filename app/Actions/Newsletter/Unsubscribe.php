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
        if ($subscriber->status === NewsletterStatus::Unsubscribed) {
            return;
        }

        $subscriber->update(['status' => NewsletterStatus::Unsubscribed, 'unsubscribed_at' => now()]);

        if ($sync) {
            SyncNewsletterSubscriber::dispatch($subscriber->email, false);
        }
    }
}
