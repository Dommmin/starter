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

    /**
     * @param  list<array{title: string, url: string}>  $materials  Replaces the welcome file.
     */
    public function __construct(
        public readonly string $unsubscribeUrl,
        public readonly ?string $downloadUrl,
        public readonly array $materials = [],
    ) {
        parent::__construct();
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        $mail = $this->mail($notifiable, 'confirmed');

        if (count($this->materials) === 1) {
            $mail->action(__('public.newsletter.mail.magnet.action', [], $notifiable->locale), $this->materials[0]['url']);
        } elseif ($this->materials !== []) {
            $mail->line(__('public.newsletter.mail.magnet.materials', [], $notifiable->locale));

            foreach ($this->materials as $material) {
                // An editor's title must not break out of the link text.
                $title = str_replace(['[', ']'], ['(', ')'], $material['title']);
                $mail->line("[{$title}]({$material['url']})");
            }
        } elseif ($this->downloadUrl !== null) {
            $mail->action(__('public.newsletter.mail.confirmed.download', [], $notifiable->locale), $this->downloadUrl);
        }

        return $this->withUnsubscribe($mail, $notifiable, $this->unsubscribeUrl);
    }
}
