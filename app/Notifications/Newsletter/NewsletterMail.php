<?php

namespace App\Notifications\Newsletter;

use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Services\Newsletter\NewsletterMailer;
use DateTime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Middleware\RateLimited;
use Symfony\Component\Mime\Email;

/**
 * A queued mail to a subscriber, in their language. Encrypted in the queue
 * because the payload holds signed links. Retried for a day: a released job
 * of the rate limiter or a temporary refusal of SES must not lose the tail of
 * a send.
 */
abstract class NewsletterMail extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @var list<int> */
    public array $backoff = [60, 900, 3600];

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

    public function retryUntil(): DateTime
    {
        return now()->addDay()->toDateTime();
    }

    /**
     * The sending pace of the SES account, shared by the whole application.
     *
     * @return list<RateLimited>
     */
    public function middleware(?NewsletterSubscriber $notifiable = null, string $channel = 'mail'): array
    {
        return [new RateLimited(NewsletterMailer::RATE_LIMITER)];
    }

    /**
     * @param  array<string, string>  $replace
     */
    protected function mail(NewsletterSubscriber $subscriber, string $key, array $replace = []): MailMessage
    {
        $replace = ['app' => (string) config('app.name'), ...$replace];
        $prefix = "public.newsletter.mail.{$key}";

        $mail = (new MailMessage)
            ->subject(__("{$prefix}.subject", $replace, $subscriber->locale))
            ->line(__("{$prefix}.line", $replace, $subscriber->locale));

        $setting = NewsletterSetting::current();
        $from = NewsletterMailer::from($setting);
        $mail->from($from['address'], $from['name']);

        $mailer = NewsletterMailer::mailer($setting);

        if ($mailer !== null) {
            $mail->mailer($mailer);
        }

        $configurationSet = NewsletterMailer::configurationSet($setting);

        if ($configurationSet !== null) {
            $mail->withSymfonyMessage(function (Email $message) use ($configurationSet): void {
                $message->getHeaders()->addTextHeader('X-SES-CONFIGURATION-SET', $configurationSet);
            });
        }

        return $mail;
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
