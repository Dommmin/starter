<?php

namespace App\Jobs;

use App\Services\Newsletter\MailerLiteSync;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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

    public function __construct(
        public readonly string $email,
        public readonly bool $subscribed,
    ) {
        $this->afterCommit();
    }

    public function handle(MailerLiteSync $mailerLite): void
    {
        $mailerLite->push($this->email, $this->subscribed);
    }
}
