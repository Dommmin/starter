<?php

use App\Models\NewsletterSubscriber;
use App\Repositories\Notifications\PanelNotificationRepository;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('audit:prune')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping();

// Conversations of the panel chat, with their messages and run states.
Schedule::command('assistant:prune-conversations')
    ->daily()
    ->onOneServer()
    ->withoutOverlapping();

// A chat run whose job was lost would keep its conversation busy for good.
Schedule::command('assistant:expire-chat-runs')
    ->everyFiveMinutes()
    ->onOneServer()
    ->withoutOverlapping();

// A failed chat job keeps its (encrypted) prompt; it goes with the chat
// retention period, like the conversation itself.
Schedule::command('queue:prune-failed', ['--hours' => (int) config('assistant.chat.retention_days') * 24])
    ->daily()
    ->onOneServer();

Schedule::command('change-log:prune')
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
