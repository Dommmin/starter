<?php

namespace App\Actions\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\ConfirmSubscription;
use App\Services\Newsletter\NewsletterLinks;
use Illuminate\Support\Str;
use SensitiveParameter;

class Subscribe
{
    /** Minutes between two confirmation mails to one address. */
    private const int RESEND_MINUTES = 10;

    public function __construct(private readonly NewsletterLinks $links) {}

    /**
     * Whatever the address already is, the caller answers the same way.
     */
    public function handle(#[SensitiveParameter] string $email, string $locale, string $source): void
    {
        $subscriber = NewsletterSubscriber::query()->createOrFirst(
            ['email' => Str::lower(trim($email))],
            ['locale' => $locale, 'status' => NewsletterStatus::Pending, 'source' => $source, 'consented_at' => now()],
        );

        if (! $subscriber->wasRecentlyCreated) {
            $waiting = $subscriber->status === NewsletterStatus::Pending
                && $subscriber->consented_at->gt(now()->subMinutes(self::RESEND_MINUTES));

            if ($subscriber->status === NewsletterStatus::Active || $waiting) {
                return;
            }

            $subscriber->update([
                'status' => NewsletterStatus::Pending,
                'locale' => $locale,
                'consented_at' => now(),
                'unsubscribed_at' => null,
            ]);
        }

        $subscriber->notify(new ConfirmSubscription($this->links->confirm($subscriber)));
    }
}
