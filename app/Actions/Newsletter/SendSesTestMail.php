<?php

namespace App\Actions\Newsletter;

use App\Services\Newsletter\NewsletterMailer;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * One mail through Amazon SES with the values of the panel form, sent before
 * anything is saved. The SMTP error goes back without the login and the
 * password, which SES repeats in its message.
 */
class SendSesTestMail
{
    private const string MAILER = 'newsletter-ses-test';

    /**
     * @param  array{address: string, name: string}  $from
     * @return string|null The message to show, or null when the mail left.
     */
    public function handle(string $region, #[SensitiveParameter] string $username, #[SensitiveParameter] string $password, array $from, string $to): ?string
    {
        config(['mail.mailers.'.self::MAILER => NewsletterMailer::smtpConfig($region, $username, $password)]);
        Mail::purge(self::MAILER);

        try {
            Mail::mailer(self::MAILER)->raw(__('admin.newsletter.sesTestBody'), function (Message $message) use ($from, $to): void {
                $message->to($to)
                    ->from($from['address'], $from['name'])
                    ->subject(__('admin.newsletter.sesTestSubject'));
            });
        } catch (TransportExceptionInterface $exception) {
            return str_replace([$username, $password], '***', $exception->getMessage());
        }

        return null;
    }
}
