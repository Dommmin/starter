<?php

namespace App\Notifications\Newsletter;

use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;

class SubscriptionConfirmed extends NewsletterMail
{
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
