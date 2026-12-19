<?php

use App\Enums\NewsletterDelivery;
use App\Models\NewsletterSetting;
use Illuminate\Support\Facades\DB;

test('the SES secrets are encrypted at rest and hidden', function () {
    $setting = NewsletterSetting::factory()->ses()->create();

    expect(DB::table('newsletter_settings')->value('ses_smtp_password'))->not->toBe('test-smtp-password')
        ->and($setting->toArray())->not->toHaveKeys(['ses_smtp_username', 'ses_smtp_password'])
        ->and($setting->delivery)->toBe(NewsletterDelivery::Ses);
});

test('without a settings row the newsletter goes through the app mailer', function () {
    expect(NewsletterSetting::current()->delivery)->toBe(NewsletterDelivery::App);
});
