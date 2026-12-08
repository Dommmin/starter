<?php

namespace App\Notifications\Newsletter;

use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * A queued mail to a subscriber, in their language. Encrypted in the queue
 * because the payload holds signed links.
 */
abstract class NewsletterMail extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct()
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(NewsletterSubscriber $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @param  array<string, string>  $replace
     */
    protected function mail(NewsletterSubscriber $subscriber, string $key, array $replace = []): MailMessage
    {
        $replace = ['app' => (string) config('app.name'), ...$replace];
        $prefix = "public.newsletter.mail.{$key}";

        return (new MailMessage)
            ->subject(__("{$prefix}.subject", $replace, $subscriber->locale))
            ->line(__("{$prefix}.line", $replace, $subscriber->locale));
    }

    /**
     * Adds the way out: a link in the text and the one-click headers.
     */
    protected function withUnsubscribe(MailMessage $mail, NewsletterSubscriber $subscriber, string $url): MailMessage
    {
        return $mail
            ->line(__('public.newsletter.mail.unsubscribe', ['url' => $url], $subscriber->locale))
            ->withSymfonyMessage(function (Email $message) use ($url): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$url}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
