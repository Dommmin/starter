<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

function scheduledEvent(string $command): ?Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, $command));
}

test('the heartbeat command stores the current timestamp', function () {
    $this->freezeSecond();

    $this->artisan('ops:heartbeat')->assertSuccessful();

    expect((int) Cache::get('ops:heartbeat:scheduler'))->toBe(now()->getTimestamp());
});

const SYNTHETIC_PING = 'https://ping.example.test/synthetic-token';

test('the heartbeat pings the configured monitor once per run', function () {
    Http::fake();
    config(['ops.heartbeat.ping_url' => SYNTHETIC_PING]);

    $this->artisan('ops:heartbeat')->assertSuccessful();

    Http::assertSentCount(1);
    Http::assertSent(fn ($request): bool => $request->method() === 'GET' && $request->url() === SYNTHETIC_PING);
});

test('the heartbeat is recorded and silent when the ping fails', function (callable $fake) {
    $this->freezeSecond();
    Http::fake($fake);
    config(['ops.heartbeat.ping_url' => SYNTHETIC_PING]);
    $records = [];
    Log::listen(function ($message) use (&$records): void {
        $records[] = $message->message.json_encode($message->context);
    });

    $this->artisan('ops:heartbeat')->assertSuccessful();

    expect((int) Cache::get('ops:heartbeat:scheduler'))->toBe(now()->getTimestamp())
        ->and(implode("\n", $records))->not->toContain('synthetic-token')->not->toContain('ping.example.test');
})->with([
    'server error' => [fn () => fn () => Http::response('', 500)],
    'timeout' => [fn () => fn () => throw new ConnectionException('cURL error 28 for '.SYNTHETIC_PING)],
]);

test('the heartbeat makes no request without a usable ping url', function (?string $url) {
    Http::fake();
    config(['ops.heartbeat.ping_url' => $url]);

    $this->artisan('ops:heartbeat')->assertSuccessful();

    Http::assertNothingSent();
})->with([null, '', 'not-a-url', 'ftp://ping.example.test/x']);

test('operational commands are scheduled on one server', function (string $command, string $expression) {
    $event = scheduledEvent($command);

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe($expression)
        ->and($event->onOneServer)->toBeTrue();
})->with([
    ['ops:heartbeat', '* * * * *'],
    ['ops:check-backup', '0 * * * *'],
    ['horizon:snapshot', '*/5 * * * *'],
]);

test('the backup check is skipped without a configured status file', function () {
    config(['ops.backup.status_file' => null]);
    Log::spy();

    $this->artisan('ops:check-backup')->assertSuccessful();

    Log::shouldNotHaveReceived('critical');
});

test('a missing backup status raises a critical alert', function () {
    config(['ops.backup.status_file' => storage_path('framework/testing/missing-backup-status')]);
    Log::spy();

    $this->artisan('ops:check-backup')->assertFailed();

    Log::shouldHaveReceived('critical')->once()->with('ops.backup.missing', ['max_age_hours' => 26]);
});

test('a stale backup raises a critical alert and a fresh one passes', function () {
    $this->freezeSecond();
    $statusFile = tempnam(sys_get_temp_dir(), 'backup-status');
    config(['ops.backup.status_file' => $statusFile, 'ops.backup.max_age_hours' => 26]);
    Log::spy();

    file_put_contents($statusFile, now()->subHours(27)->toIso8601String());
    $this->artisan('ops:check-backup')->assertFailed();
    Log::shouldHaveReceived('critical')->once()->with('ops.backup.stale', ['age_hours' => 27, 'max_age_hours' => 26]);

    file_put_contents($statusFile, now()->subHours(2)->toIso8601String());
    $this->artisan('ops:check-backup')->assertSuccessful();

    unlink($statusFile);
});
