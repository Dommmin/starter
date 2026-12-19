<?php

use App\Enums\Module;
use App\Enums\NewsletterStatus;
use App\Jobs\SyncNewsletterSubscriber;
use App\Models\NewsletterSubscriber;
use App\Repositories\Notifications\PanelNotificationRepository;
use App\Services\Newsletter\MailerLiteSync;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('newsletter:sync-mailerlite {--dry-run : Count confirmed subscribers without queuing jobs}', function (): int {
    if (config('demo.enabled') || ! Module::Newsletter->isEnabled() || ! app(MailerLiteSync::class)->isConfigured()) {
        $this->error('Enable the local newsletter and configure MailerLite on a real installation first.');

        return 1;
    }

    $subscribers = NewsletterSubscriber::query()->where('status', NewsletterStatus::Active);

    if ($this->option('dry-run')) {
        $this->info($subscribers->count().' confirmed subscribers would be queued.');

        return 0;
    }

    $count = 0;

    foreach ($subscribers->lazyById(200) as $subscriber) {
        SyncNewsletterSubscriber::dispatch($subscriber->email, true, resubscribe: false);
        $count++;
    }

    $this->info($count.' confirmed subscribers queued for MailerLite synchronisation.');

    return 0;
})->purpose('Synchronise the confirmed local list with MailerLite without reactivating suppressed addresses');

Schedule::command('audit:prune')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('contact:retry-failed')
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// Once per message; the hour is in the application timezone (UTC).
Schedule::command('contact:remind-unanswered')
    ->weekdays()
    ->at('07:50')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('contact:prune')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('content:purge-trash')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping();

// Draws the image of a scheduled article once its date passes, and catches
// articles published outside the editor and a renamed site.
Schedule::command('og:generate')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('ops:heartbeat')
    ->everyMinute()
    ->onOneServer();

Schedule::command('ops:check-backup')
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping();

// Monday morning summary for the site owner; sends nothing without REPORT_EMAIL.
Schedule::command('ops:weekly-report')
    ->weeklyOn(1, '07:00')
    ->onOneServer()
    ->withoutOverlapping();

// Core Web Vitals via PageSpeed Insights plus the llms.txt check, once a day at night.
Schedule::command('ops:check-pagespeed')
    ->dailyAt('03:30')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->onOneServer();

Schedule::command('horizon:snapshot')
    ->everyFiveMinutes()
    ->onOneServer();

Schedule::command('demo:reset')
    ->hourlyAt((string) config('demo.reset_minute'))
    ->onOneServer()
    ->withoutOverlapping()
    ->when(fn (): bool => (bool) config('demo.enabled'));

Schedule::call(fn () => app(PanelNotificationRepository::class)->prune())
    ->name('notifications:prune')
    ->daily()
    ->onOneServer();

Schedule::command('model:prune', ['--model' => [NewsletterSubscriber::class]])
    ->daily();
