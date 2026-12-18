<?php

namespace App\Notifications\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;

class SubscriptionConfirmed extends NewsletterMail
{
    /** The reader may have left since the confirmation was queued. */
    public function shouldSend(NewsletterSubscriber $notifiable, string $channel): bool
    {
        return NewsletterSubscriber::query()->whereKey($notifiable->id)->where('status', NewsletterStatus::Active)->exists();
    }

    public function __construct(
        public readonly string $unsubscribeUrl,
        public readonly ?string $downloadUrl,
    ) {
        parent::__construct();
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        $mail = $this->mail($notifiable, 'confirmed');

        if ($this->downloadUrl !== null) {
            $mail->action(__('public.newsletter.mail.confirmed.download', [], $notifiable->locale), $this->downloadUrl);
        }

        return $this->withUnsubscribe($mail, $notifiable, $this->unsubscribeUrl);
    }
}
