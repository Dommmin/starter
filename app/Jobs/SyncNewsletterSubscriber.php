<?php

namespace App\Jobs;

use App\Actions\Newsletter\MarkUndeliverable;
use App\Actions\Newsletter\Unsubscribe;
use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use App\Services\Newsletter\MailerLiteSync;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/**
 * Carries the address, not the model, so that a deleted subscriber is still
 * unsubscribed at the provider. Encrypted in the queue for that reason.
 */
class SyncNewsletterSubscriber implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public int $timeout = 30;

    public bool $resubscribe = true;

    public function __construct(
        public readonly string $email,
        public readonly bool $subscribed,
        bool $resubscribe = true,
    ) {
        $this->resubscribe = $resubscribe;
        $this->afterCommit();
    }

    /** @return list<WithoutOverlapping> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping(hash('sha256', $this->email)))->releaseAfter(15)->expireAfter(60)];
    }

    public function handle(MailerLiteSync $mailerLite, Unsubscribe $unsubscribe, MarkUndeliverable $undeliverable): void
    {
        $subscriber = NewsletterSubscriber::query()->where('email', $this->email)->first();
        $isActive = $subscriber?->status === NewsletterStatus::Active;

        if ($isActive !== $this->subscribed) {
            return;
        }

        $remoteStatus = $mailerLite->push($this->email, $subscriber, $this->resubscribe);

        if (! $isActive || $remoteStatus === null) {
            return;
        }

        $current = NewsletterSubscriber::query()
            ->whereKey($subscriber->id)
            ->where('status', NewsletterStatus::Active)
            ->where('confirmed_at', $subscriber->confirmed_at)
            ->first();

        if ($current === null) {
            return;
        }

        if ($remoteStatus === NewsletterStatus::Unsubscribed) {
            $unsubscribe->handle($current, sync: false);
        } else {
            $undeliverable->handle($current, $remoteStatus, sync: false);
        }
    }
}
