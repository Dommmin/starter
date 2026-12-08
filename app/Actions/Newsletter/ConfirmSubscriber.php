<?php

namespace App\Actions\Newsletter;

use App\Enums\NewsletterStatus;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\SubscriptionConfirmed;
use App\Services\Newsletter\NewsletterLinks;

class ConfirmSubscriber
{
    public function __construct(private readonly NewsletterLinks $links) {}

    /**
     * Only a waiting sign-up becomes active: an old link does not bring back a
     * reader who has left.
     */
    public function handle(NewsletterSubscriber $subscriber): void
    {
        $confirmed = NewsletterSubscriber::query()
            ->whereKey($subscriber->id)
            ->where('status', NewsletterStatus::Pending)
            ->update(['status' => NewsletterStatus::Active, 'confirmed_at' => now()]);

        if ($confirmed === 0) {
            return;
        }

        SyncNewsletterSubscriber::dispatch($subscriber->email, true);

        $hasGift = NewsletterSetting::current()->leadMagnet?->hasPassedScan() === true;

        $subscriber->refresh()->notify(new SubscriptionConfirmed(
            $this->links->unsubscribe($subscriber),
            $hasGift ? $this->links->download($subscriber) : null,
        ));
    }
}
