<?php

namespace App\Notifications\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;

class ConfirmSubscription extends NewsletterMail
{
    public function __construct(public readonly string $url)
    {
        parent::__construct();
    }

    public function shouldSend(NewsletterSubscriber $notifiable, string $channel): bool
    {
        return NewsletterSubscriber::query()->whereKey($notifiable->id)->where('status', NewsletterStatus::Pending)->exists();
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        return $this->mail($notifiable, 'confirm')
            ->action(__('public.newsletter.mail.confirm.action', [], $notifiable->locale), $this->url)
            ->line(__('public.newsletter.mail.confirm.ignore', [], $notifiable->locale));
    }
}
