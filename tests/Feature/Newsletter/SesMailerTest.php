<?php

use App\Enums\NewsletterDelivery;
use App\Enums\NewsletterStatus;
use App\Models\NewsletterSetting;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\Newsletter\ConfirmSubscription;
use App\Notifications\Newsletter\SubscriptionConfirmed;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    config(['modules.newsletter' => true]);

    $this->subscriber = NewsletterSubscriber::factory()->create();
    $this->url = 'https://example.test/newsletter-subscriptions/1/confirm';
});

test('newsletter mails go through SES and other mails do not', function () {
    NewsletterSetting::factory()->ses()->create();

    $mail = (new ConfirmSubscription($this->url))->toMail($this->subscriber);

    expect($mail->mailer)->toBe('newsletter-ses')
        ->and(config('mail.mailers.newsletter-ses.host'))->toBe('email-smtp.eu-central-1.amazonaws.com')
        ->and((new ResetPassword('token'))->toMail(User::factory()->create())->mailer)->toBeNull();
});

test('a settings change reaches the next mail without a restart', function () {
    NewsletterSetting::factory()->ses()->create();
    $notification = new ConfirmSubscription($this->url);

    $notification->toMail($this->subscriber);
    expect(config('mail.mailers.newsletter-ses.host'))->toBe('email-smtp.eu-central-1.amazonaws.com');

    $setting = NewsletterSetting::current();
    $setting->setAttribute('ses_region', 'eu-west-1');
    $setting->save();

    $notification->toMail($this->subscriber);
    expect(config('mail.mailers.newsletter-ses.host'))->toBe('email-smtp.eu-west-1.amazonaws.com');
});

test('unchanged settings keep the open SMTP connection between mails', function () {
    NewsletterSetting::factory()->ses()->create();
    $notification = new ConfirmSubscription($this->url);

    $notification->toMail($this->subscriber);
    $first = Mail::mailer('newsletter-ses');

    $notification->toMail($this->subscriber);

    expect(Mail::mailer('newsletter-ses'))->toBe($first);
});

test('the app delivery keeps the default mailer', function () {
    $mail = (new ConfirmSubscription($this->url))->toMail($this->subscriber);

    expect($mail->mailer)->toBeNull()
        ->and(config('mail.mailers.newsletter-ses'))->toBeNull();
});

test('the sender comes from the panel or falls back to the app', function () {
    NewsletterSetting::factory()->create(['from_address' => 'news@example.test', 'from_name' => 'News']);

    expect((new ConfirmSubscription($this->url))->toMail($this->subscriber)->from)
        ->toBe(['news@example.test', 'News']);

    $setting = NewsletterSetting::current();
    $setting->setAttribute('from_address', null);
    $setting->setAttribute('from_name', null);
    $setting->save();

    expect((new ConfirmSubscription($this->url))->toMail($this->subscriber)->from)
        ->toBe([config('mail.from.address'), config('mail.from.name')]);
});

test('the configuration set header is added only for SES', function () {
    NewsletterSetting::factory()->ses()->create(['ses_configuration_set' => 'newsletter-events']);

    $ses = new Email;
    foreach ((new ConfirmSubscription($this->url))->toMail($this->subscriber)->callbacks as $callback) {
        $callback($ses);
    }

    expect($ses->getHeaders()->get('X-SES-CONFIGURATION-SET')?->getBodyAsString())->toBe('newsletter-events');

    $setting = NewsletterSetting::current();
    $setting->setAttribute('delivery', NewsletterDelivery::App);
    $setting->save();

    $app = new Email;
    foreach ((new ConfirmSubscription($this->url))->toMail($this->subscriber)->callbacks as $callback) {
        $callback($app);
    }

    expect($app->getHeaders()->has('X-SES-CONFIGURATION-SET'))->toBeFalse();
});

test('a confirmed mail is not sent after leaving', function () {
    $subscriber = NewsletterSubscriber::factory()->active()->create();
    $notification = new SubscriptionConfirmed('https://example.test/u', null);

    expect($notification->shouldSend($subscriber, 'mail'))->toBeTrue();

    foreach ([NewsletterStatus::Unsubscribed, NewsletterStatus::Bounced, NewsletterStatus::Complained] as $status) {
        $subscriber->update(['status' => $status]);

        expect($notification->shouldSend($subscriber, 'mail'))->toBeFalse();
    }
});

test('newsletter mails retry for a day and are rate limited', function () {
    $notification = new ConfirmSubscription($this->url);

    expect($notification->retryUntil()->getTimestamp())->toBe(now()->addDay()->getTimestamp())
        ->and($notification->middleware()[0])->toBeInstanceOf(RateLimited::class);
});
