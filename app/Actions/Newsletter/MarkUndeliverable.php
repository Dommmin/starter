<?php

namespace App\Actions\Newsletter;

use App\Enums\NewsletterStatus;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\NewsletterSubscriber;
use InvalidArgumentException;

/**
 * A hard bounce or a spam complaint blocks the address for good: neither a
 * later unsubscribe link nor the provider overwrites the status.
 */
class MarkUndeliverable
{
    /**
     * @param  bool  $sync  False when the provider itself reported it.
     */
    public function handle(NewsletterSubscriber $subscriber, NewsletterStatus $status, bool $sync = true): void
    {
        if (! in_array($status, [NewsletterStatus::Bounced, NewsletterStatus::Complained], true)) {
            throw new InvalidArgumentException('Only a bounce or a complaint blocks an address.');
        }

        if ($subscriber->status === $status) {
            return;
        }

        $subscriber->update(['status' => $status, 'unsubscribed_at' => now()]);

        if ($sync) {
            SyncNewsletterSubscriber::dispatch($subscriber->email, false);
        }
    }
}
