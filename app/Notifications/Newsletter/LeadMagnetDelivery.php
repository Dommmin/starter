<?php

namespace App\Notifications\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\LeadMagnet;
use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The material an already confirmed reader asked for. It is a separate mail:
 * nothing has to be confirmed again.
 */
class LeadMagnetDelivery extends NewsletterMail
{
    public function __construct(
        public readonly LeadMagnet $magnet,
        public readonly string $downloadUrl,
        public readonly string $unsubscribeUrl,
    ) {
        parent::__construct();
    }

    /** The reader may have left, and the material may be gone or taken down. */
    public function shouldSend(NewsletterSubscriber $notifiable, string $channel): bool
    {
        return NewsletterSubscriber::query()->whereKey($notifiable->id)->where('status', NewsletterStatus::Active)->exists()
            && $this->magnet->fresh()?->isDeliverable() === true;
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        $mail = $this->mail($notifiable, 'magnet', ['title' => $this->magnet->titleIn($notifiable->locale)])
            ->action(__('public.newsletter.mail.magnet.action', [], $notifiable->locale), $this->downloadUrl);

        return $this->withUnsubscribe($mail, $notifiable, $this->unsubscribeUrl);
    }
}
