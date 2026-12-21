<?php

namespace App\Actions\LeadMagnets;

use App\Actions\Newsletter\Subscribe;
use App\Enums\NewsletterStatus;
use App\Models\LeadMagnet;
use App\Models\LeadMagnetRequest;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\LeadMagnetDelivery;
use App\Services\Newsletter\NewsletterLinks;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * A reader asks for one material. Whatever the address already is, the caller
 * answers the same way: a new or lapsed address confirms the sign-up first
 * and gets the material with the confirmation mail, a confirmed one gets it
 * at once.
 */
class RequestLeadMagnet
{
    /** Minutes between two mails with the same material to one address. */
    public const int RESEND_MINUTES = 10;

    public function __construct(
        private readonly Subscribe $subscribe,
        private readonly NewsletterLinks $links,
    ) {}

    public function handle(LeadMagnet $magnet, #[SensitiveParameter] string $email, string $locale, string $source): void
    {
        if (! $magnet->enabled) {
            return;
        }

        $subscriber = $this->subscriber($email);

        if ($subscriber?->status !== NewsletterStatus::Active) {
            // Only a first sign-up is remembered as coming from this material.
            $this->subscribe->handle($email, $locale, "magnet:{$magnet->slug}");
            $subscriber = $this->subscriber($email);
        }

        if ($subscriber === null) {
            return;
        }

        $request = LeadMagnetRequest::query()->updateOrCreate(
            ['lead_magnet_id' => $magnet->id, 'newsletter_subscriber_id' => $subscriber->id],
            ['source' => $source, 'requested_at' => now()],
        );

        if ($subscriber->status !== NewsletterStatus::Active || ! $magnet->isDeliverable()) {
            return;
        }

        // The limit counts from the last mail, so repeated requests do not
        // keep pushing the window away.
        if ($request->last_sent_at?->gt(now()->subMinutes(self::RESEND_MINUTES)) === true) {
            return;
        }

        $subscriber->notify(new LeadMagnetDelivery(
            $magnet,
            $this->links->leadMagnet($subscriber, $magnet),
            $this->links->unsubscribe($subscriber),
        ));

        $request->update([
            'last_sent_at' => now(),
            'delivered_at' => $request->delivered_at ?? now(),
        ]);
    }

    private function subscriber(#[SensitiveParameter] string $email): ?NewsletterSubscriber
    {
        return NewsletterSubscriber::query()->where('email', Str::lower(trim($email)))->first();
    }
}
