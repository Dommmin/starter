<?php

namespace App\Actions\Newsletter;

use App\Enums\Module;
use App\Enums\NewsletterStatus;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\LeadMagnetRequest;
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

        $subscriber->refresh();

        [$materials, $requests] = Module::LeadMagnets->isEnabled() ? $this->waitingMaterials($subscriber) : [[], []];

        if ($materials !== []) {
            LeadMagnetRequest::query()->whereKey($requests)->update(['delivered_at' => now(), 'last_sent_at' => now()]);

            $subscriber->notify(new SubscriptionConfirmed($this->links->unsubscribe($subscriber), null, $materials));

            return;
        }

        $hasGift = NewsletterSetting::current()->leadMagnet?->hasPassedScan() === true;

        $subscriber->notify(new SubscriptionConfirmed(
            $this->links->unsubscribe($subscriber),
            $hasGift ? $this->links->download($subscriber) : null,
        ));
    }

    /**
     * Links to the materials the reader asked for and has not been sent yet,
     * with the ids of the requests they belong to.
     *
     * @return array{list<array{title: string, url: string}>, list<int>}
     */
    private function waitingMaterials(NewsletterSubscriber $subscriber): array
    {
        $materials = [];
        $requests = [];

        $waiting = LeadMagnetRequest::query()
            ->where('newsletter_subscriber_id', $subscriber->id)
            ->whereNull('delivered_at')
            ->with('magnet.file')
            ->orderBy('id')
            ->get();

        foreach ($waiting as $request) {
            $magnet = $request->magnet;

            if ($magnet?->isDeliverable() !== true) {
                continue;
            }

            $materials[] = [
                'title' => $magnet->titleIn($subscriber->locale),
                'url' => $this->links->leadMagnet($subscriber, $magnet),
            ];
            $requests[] = $request->id;
        }

        return [$materials, $requests];
    }
}
