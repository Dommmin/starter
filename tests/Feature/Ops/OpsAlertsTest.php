<?php

use App\Jobs\SendContactMessage;
use App\Listeners\ReportFailedJob;
use App\Listeners\ReportLongQueueWait;
use App\Mail\OpsAlertMail;
use App\Services\Ops\OpsAlerter;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Laravel\Horizon\Events\LongWaitDetected;

function failedJobEvent(): JobFailed
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('resolveName')->andReturn(SendContactMessage::class);
    $job->shouldReceive('getQueue')->andReturn('default');
    $job->shouldReceive('uuid')->andReturn('00000000-0000-4000-8000-000000000001');

    return new JobFailed('redis', $job, new RuntimeException('SMTP rejected jane@example.test'));
}

/*
 * Listeners are invoked directly: Horizon's own listeners for the same
 * events write to Redis, which the test environment does not provide.
 */
test('the failed job and long wait listeners are registered', function () {
    Event::fake();

    Event::assertListening(JobFailed::class, ReportFailedJob::class);
    Event::assertListening(LongWaitDetected::class, ReportLongQueueWait::class);
});

test('a failed job is logged as critical without the payload or exception message', function () {
    Mail::fake();
    Log::spy();

    app(ReportFailedJob::class)->handle(failedJobEvent());

    Log::shouldHaveReceived('critical')->once()->withArgs(fn (string $message, array $context): bool => $message === 'ops.queue.job_failed'
        && $context['job'] === SendContactMessage::class
        && $context['queue'] === 'default'
        && $context['exception'] === RuntimeException::class
        && ! str_contains(json_encode($context), 'jane@example.test'));
    Mail::assertNothingSent();
});

test('with OPS_ALERT_EMAIL a deduplicated alert mail is sent synchronously', function () {
    config(['ops.alerts.mail_to' => 'ops@example.test']);
    Mail::fake();

    app(ReportFailedJob::class)->handle(failedJobEvent());
    app(ReportFailedJob::class)->handle(failedJobEvent());

    Mail::assertSent(OpsAlertMail::class, 1);
    Mail::assertSent(OpsAlertMail::class, fn (OpsAlertMail $mail): bool => $mail->hasTo('ops@example.test')
        && $mail->event === 'ops.queue.job_failed');
    Mail::assertNothingQueued();

    expect((new OpsAlertMail('ops.queue.job_failed', ['job' => 'X'], 'testing', null))->render())
        ->toContain('ops.queue.job_failed')
        ->toContain('job: X');
});

test('a horizon long wait raises an operator alert', function () {
    Log::spy();

    app(ReportLongQueueWait::class)->handle(new LongWaitDetected('redis', 'default', 420));

    Log::shouldHaveReceived('critical')->once()->with('ops.queue.long_wait', [
        'connection' => 'redis',
        'queue' => 'default',
        'wait_seconds' => 420,
    ]);
});

test('a failing alert mail never breaks the caller', function () {
    config(['ops.alerts.mail_to' => 'ops@example.test']);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('mailer down'));
    Log::spy();

    app(OpsAlerter::class)->critical('backup.failed');

    Log::shouldHaveReceived('critical')->once()->with('ops.backup.failed', []);
    Log::shouldHaveReceived('warning')->once()->with('ops.alert_mail_failed', [
        'alert' => 'ops.backup.failed',
        'exception' => RuntimeException::class,
    ]);
});

test('the alert mail subject starts with the client id when one is set', function () {
    config(['ops.client_id' => 'acme']);

    $mail = new OpsAlertMail('ops.queue.job_failed', ['job' => 'X'], 'production', '20261218T101500Z');

    expect($mail->envelope()->subject)->toBe('[acme][production] ops.queue.job_failed');
});

test('the alert mail subject falls back to the app name without a valid client id', function () {
    config(['ops.client_id' => "bad]\nid", 'app.name' => 'Starter']);

    $mail = new OpsAlertMail('ops.queue.job_failed', [], 'production', null);

    expect($mail->envelope()->subject)->toBe('[Starter][production] ops.queue.job_failed');
});

/*
 * Webhook (Slack by default): the same dedupe as the mail, never in the queue,
 * never throws and never logs the URL (it carries a token).
 */
const SYNTHETIC_WEBHOOK = 'https://hooks.slack.test/services/T000/B000/synthetic-token';

test('with a webhook URL an alert is posted once and deduplicated together with the mail', function () {
    config(['ops.alerts.mail_to' => 'ops@example.test', 'ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK, 'ops.client_id' => 'acme']);
    Mail::fake();
    Http::fake();

    app(ReportFailedJob::class)->handle(failedJobEvent());
    app(ReportFailedJob::class)->handle(failedJobEvent());

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request): bool => $request->url() === SYNTHETIC_WEBHOOK
        && $request->method() === 'POST'
        && array_keys($request->data()) === ['text']
        && str_starts_with($request['text'], ':rotating_light: *[acme][testing]* `ops.queue.job_failed`'));
    Mail::assertSent(OpsAlertMail::class, 1);
});

test('a webhook alone is enough: no mail recipient is needed', function () {
    config(['ops.alerts.mail_to' => null, 'ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK]);
    Mail::fake();
    Http::fake();

    app(OpsAlerter::class)->critical('backup.failed', ['age_hours' => 30]);

    Http::assertSentCount(1);
    Mail::assertNothingSent();
});

test('no webhook URL means no request', function () {
    config(['ops.alerts.mail_to' => 'ops@example.test', 'ops.alerts.webhook_url' => '']);
    Mail::fake();
    Http::fake();

    app(OpsAlerter::class)->critical('backup.failed');

    Http::assertNothingSent();
    Mail::assertSent(OpsAlertMail::class, 1);
});

test('a webhook that fails never throws, the mail is still sent and the URL is not logged', function (Closure $response) {
    config(['ops.alerts.mail_to' => 'ops@example.test', 'ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK]);
    Mail::fake();
    Http::fake(['*' => $response]);
    $records = [];
    Log::listen(function ($event) use (&$records): void {
        $records[] = [$event->level, $event->message, $event->context];
    });

    app(OpsAlerter::class)->critical('backup.failed');

    Mail::assertSent(OpsAlertMail::class, 1);
    expect(array_column($records, 1))->toContain('ops.alert_webhook_failed')
        ->and(json_encode($records))->not->toContain('synthetic-token')->not->toContain('hooks.slack.test');
})->with([
    'server error' => fn () => fn () => Http::response('boom', 500),
    'rate limited' => fn () => fn () => Http::response('rate_limited', 429, ['Retry-After' => '1']),
    'timeout' => fn () => fn () => throw new ConnectionException('cURL error 28: timed out for '.SYNTHETIC_WEBHOOK),
]);

test('a 429 from slack is not retried and does not stop the mail', function () {
    config(['ops.alerts.mail_to' => 'ops@example.test', 'ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK]);
    Mail::fake();
    Http::fake(['*' => Http::response('rate_limited', 429, ['Retry-After' => '1'])]);

    app(OpsAlerter::class)->critical('backup.failed');

    Http::assertSentCount(1);
    Mail::assertSent(OpsAlertMail::class, 1);
});

test('the webhook payload carries no exception message and no payload data', function () {
    config(['ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK]);
    Http::fake();

    app(ReportFailedJob::class)->handle(failedJobEvent());

    Http::assertSent(fn (Request $request): bool => str_contains($request['text'], RuntimeException::class)
        && ! str_contains(json_encode($request->data()), 'jane@example.test')
        && ! str_contains(json_encode($request->data()), 'SMTP rejected'));
});

test('the json format posts the same fields as a plain array', function () {
    config(['ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK, 'ops.alerts.webhook_format' => 'json', 'ops.client_id' => 'acme', 'ops.release' => '20261218T101500Z']);
    Http::fake();

    app(OpsAlerter::class)->critical('backup.failed', ['age_hours' => 30]);

    Http::assertSent(fn (Request $request): bool => $request->data() === [
        'event' => 'ops.backup.failed',
        'client' => 'acme',
        'environment' => 'testing',
        'release' => '20261218T101500Z',
        'context' => ['age_hours' => 30],
    ]);
});

test('an unknown format falls back to slack and the default is slack', function () {
    expect(config('ops.alerts.webhook_format'))->toBe('slack');

    config(['ops.alerts.webhook_url' => SYNTHETIC_WEBHOOK, 'ops.alerts.webhook_format' => 'xml']);
    Http::fake();

    app(OpsAlerter::class)->critical('backup.failed');

    Http::assertSent(fn (Request $request): bool => array_keys($request->data()) === ['text']);
});
