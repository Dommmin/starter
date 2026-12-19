<?php

use App\Mail\OpsAlertMail;
use App\Mail\WeeklyReportMail;
use App\Models\SiteSetting;
use App\Services\Ops\OpsAlerter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    Cache::flush();
    config([
        'ops.alerts.mail_to' => 'env-ops@acme.test',
        'ops.alerts.webhook_url' => null,
        'ops.report.mail_to' => 'env-owner@acme.test',
        'ops.report.seo_audit' => false,
    ]);
});

test('alerts go to the recipients saved in the panel before the environment ones', function () {
    SiteSetting::factory()->create(['ops_alert_emails' => 'panel-one@acme.test, panel-two@acme.test']);

    app(OpsAlerter::class)->critical('test_event', ['a' => 1]);

    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->hasTo('panel-one@acme.test')
        && $mail->hasTo('panel-two@acme.test')
        && ! $mail->hasTo('env-ops@acme.test'));
});

test('alerts fall back to the environment recipient when the panel has none', function (?string $saved) {
    SiteSetting::factory()->create(['ops_alert_emails' => $saved]);

    app(OpsAlerter::class)->critical('test_event');

    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->hasTo('env-ops@acme.test') && count($mail->to) === 1);
})->with([null, '']);

test('an alert still reaches the environment recipient when the database cannot be read', function () {
    SiteSetting::addGlobalScope('database_down', function (): never {
        throw new RuntimeException('SQLSTATE[08006]: connection refused');
    });

    try {
        app(OpsAlerter::class)->critical('database_down');
    } finally {
        SiteSetting::clearBootedModels();
    }

    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->hasTo('env-ops@acme.test'));
});

test('the weekly report goes to the recipients saved in the panel before the environment ones', function () {
    SiteSetting::factory()->create(['ops_report_emails' => 'panel-owner@acme.test, not-an-address']);

    $this->artisan('ops:weekly-report')->assertSuccessful();

    Mail::assertSent(WeeklyReportMail::class, fn (WeeklyReportMail $mail): bool => $mail->hasTo('panel-owner@acme.test')
        && count($mail->to) === 1);
});

test('the weekly report falls back to the environment recipient when the panel has none', function () {
    SiteSetting::factory()->create(['ops_report_emails' => null]);

    $this->artisan('ops:weekly-report')->assertSuccessful();

    Mail::assertSent(WeeklyReportMail::class, fn (WeeklyReportMail $mail): bool => $mail->hasTo('env-owner@acme.test'));
});
