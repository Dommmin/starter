<?php

namespace App\Actions\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Support\Str;

/**
 * What SES reports about a mail it could not deliver or that the reader
 * marked as spam. Soft bounces and unknown addresses change nothing.
 */
class RecordSesFeedback
{
    public function __construct(private readonly MarkUndeliverable $undeliverable) {}

    /**
     * @param  array<string, mixed>  $notification
     */
    public function handle(array $notification): void
    {
        $type = $notification['notificationType'] ?? $notification['eventType'] ?? null;

        $status = match ($type) {
            'Bounce' => ($notification['bounce']['bounceType'] ?? null) === 'Permanent'
                ? NewsletterStatus::Bounced
                : null,
            'Complaint' => NewsletterStatus::Complained,
            default => null,
        };

        if ($status === null) {
            return;
        }

        $recipients = $status === NewsletterStatus::Bounced
            ? $notification['bounce']['bouncedRecipients'] ?? []
            : $notification['complaint']['complainedRecipients'] ?? [];

        foreach (is_array($recipients) ? $recipients : [] as $recipient) {
            $email = is_array($recipient) ? ($recipient['emailAddress'] ?? null) : null;

            if (! is_string($email)) {
                continue;
            }

            $subscriber = NewsletterSubscriber::query()->where('email', Str::lower(trim($email)))->first();

            if ($subscriber !== null) {
                $this->undeliverable->handle($subscriber, $status, sync: true);
            }
        }
    }
}
