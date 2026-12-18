<?php

namespace App\Services\Newsletter;

use App\Enums\NewsletterDelivery;
use App\Models\NewsletterSetting;
use Illuminate\Support\Facades\Mail;
use SensitiveParameter;

/**
 * The way newsletter mails leave the application: the mailer of the panel
 * settings, the sender and the SES configuration set. Every call reads the
 * settings again, so a change in the panel reaches the next mail without a
 * restart of the queue worker.
 */
class NewsletterMailer
{
    public const string RATE_LIMITER = 'newsletter-mail';

    /**
     * The name of the mailer to send with, or null for the app mailer.
     */
    public static function mailer(?NewsletterSetting $setting = null): ?string
    {
        $setting ??= NewsletterSetting::current();

        if ($setting->delivery !== NewsletterDelivery::Ses) {
            return null;
        }

        $config = self::smtpConfig(
            (string) $setting->ses_region,
            (string) $setting->ses_smtp_username,
            (string) $setting->ses_smtp_password,
        );

        // A long-running worker keeps its SMTP connection between mails and
        // drops it only when the panel settings changed.
        if (config('mail.mailers.newsletter-ses') !== $config) {
            config(['mail.mailers.newsletter-ses' => $config]);
            Mail::purge('newsletter-ses');
        }

        return 'newsletter-ses';
    }

    /**
     * @return array{address: string, name: string}
     */
    public static function from(?NewsletterSetting $setting = null): array
    {
        $setting ??= NewsletterSetting::current();

        return [
            'address' => (string) ($setting->from_address ?: config('mail.from.address')),
            'name' => (string) ($setting->from_name ?: config('mail.from.name')),
        ];
    }

    public static function configurationSet(?NewsletterSetting $setting = null): ?string
    {
        $setting ??= NewsletterSetting::current();

        return $setting->delivery === NewsletterDelivery::Ses && filled($setting->ses_configuration_set)
            ? $setting->ses_configuration_set
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function smtpConfig(string $region, #[SensitiveParameter] string $username, #[SensitiveParameter] string $password): array
    {
        return [
            'transport' => 'smtp',
            'scheme' => 'smtp',
            'host' => "email-smtp.{$region}.amazonaws.com",
            'port' => 587,
            'username' => $username,
            'password' => $password,
            'timeout' => 10,
        ];
    }
}
