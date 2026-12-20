<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;

beforeEach(function () {
    config([
        'ops.health.token' => 'synthetic-health-token',
        'ops.health.redis' => true,
        'ops.health.horizon' => true,
        'ops.health.scheduler' => true,
        'ops.health.scanner' => false,
        'queue.default' => 'redis',
    ]);

    Redis::shouldReceive('connection')->with('default')->andReturnSelf()->byDefault();
    Redis::shouldReceive('ping')->andReturn(true)->byDefault();

    $this->mock(MasterSupervisorRepository::class)
        ->shouldReceive('all')
        ->andReturn([(object) ['name' => 'master', 'status' => 'running']])
        ->byDefault();

    Cache::forever('ops:heartbeat:scheduler', now()->getTimestamp());
});

function readinessDetails(): array
{
    return ['X-Health-Token' => 'synthetic-health-token'];
}

test('readiness reports ok without session cookies or service details', function () {
    $response = $this->get('/health/ready');

    $response->assertOk()
        ->assertExactJson(['status' => 'ok'])
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeaderMissing('Set-Cookie');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a valid health token reveals the per-check results', function () {
    $this->get('/health/ready', readinessDetails())
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks', [
            'database' => 'ok',
            'redis' => 'ok',
            'storage' => 'ok',
            'queue' => 'ok',
            'scheduler' => 'ok',
            'scanner' => 'skipped',
        ]);
});

test('the storage check leaves no directory or file behind', function () {
    Storage::fake('local');

    $this->get('/health/ready', readinessDetails())
        ->assertOk()
        ->assertJsonPath('checks.storage', 'ok');

    expect(Storage::disk('local')->allDirectories())->toBe([])
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('a wrong health token does not reveal details', function () {
    $this->get('/health/ready', ['X-Health-Token' => 'wrong'])
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});

test('an unreachable database makes the node unready', function () {
    config([
        'database.connections.unreachable' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'database' => 'none',
            'username' => 'none',
            'password' => '',
            'options' => [PDO::ATTR_TIMEOUT => 1],
        ],
        'ops.health.database_connection' => 'unreachable',
    ]);

    $this->get('/health/ready', readinessDetails())
        ->assertServiceUnavailable()
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.database', 'fail')
        ->assertJsonPath('checks.storage', 'ok');
});

test('an unreachable Redis makes the node unready without leaking the exception', function () {
    Redis::shouldReceive('ping')->andThrow(new RedisException('Connection refused to secret-host:6379'));

    $response = $this->get('/health/ready', readinessDetails());

    $response->assertServiceUnavailable()
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.redis', 'fail');

    expect($response->getContent())->not->toContain('secret-host');
});

test('a stopped Horizon or a stale scheduler heartbeat only degrades readiness', function () {
    $this->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn([]);
    Cache::forever('ops:heartbeat:scheduler', now()->subMinutes(10)->getTimestamp());

    $this->get('/health/ready', readinessDetails())
        ->assertOk()
        ->assertJsonPath('status', 'degraded')
        ->assertJsonPath('checks.queue', 'fail')
        ->assertJsonPath('checks.scheduler', 'fail');
});

test('a paused Horizon is reported as a failed queue check', function () {
    $this->mock(MasterSupervisorRepository::class)
        ->shouldReceive('all')
        ->andReturn([(object) ['name' => 'master', 'status' => 'paused']]);

    $this->get('/health/ready', readinessDetails())
        ->assertJsonPath('checks.queue', 'fail');
});

test('disabled checks are skipped', function () {
    config(['ops.health.redis' => false, 'ops.health.scheduler' => false, 'queue.default' => 'sync']);

    $this->get('/health/ready', readinessDetails())
        ->assertOk()
        ->assertJsonPath('checks.redis', 'skipped')
        ->assertJsonPath('checks.queue', 'skipped')
        ->assertJsonPath('checks.scheduler', 'skipped');
});

test('the scanner check is skipped while the malware scanner is disabled', function () {
    config(['ops.health.scanner' => true, 'media.scanner.enabled' => false]);

    $this->get('/health/ready', readinessDetails())
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.scanner', 'skipped');
});

test('readiness is rate limited per client', function () {
    config(['ops.health.rate_limit_per_minute' => 2]);

    $this->get('/health/ready')->assertOk();
    $this->get('/health/ready')->assertOk();
    $this->get('/health/ready')->assertTooManyRequests();
});

test('the readiness command fails only when a critical dependency is down', function () {
    $this->artisan('ops:readiness')->assertSuccessful();

    Cache::forever('ops:heartbeat:scheduler', now()->subHour()->getTimestamp());
    $this->artisan('ops:readiness')->assertSuccessful();
    $this->artisan('ops:readiness --strict')->assertFailed();

    Redis::shouldReceive('ping')->andThrow(new RedisException('down'));
    $this->artisan('ops:readiness')->assertFailed();
});

test('anonymous callers and wrong tokens get no meta, version or host', function (array $headers) {
    config(['ops.client_id' => 'acme', 'ops.release' => 'abc1234']);

    $response = $this->get('/health/ready', $headers);

    $response->assertOk()->assertExactJson(['status' => 'ok']);

    expect($response->getContent())->not->toContain('acme')->not->toContain('abc1234')->not->toContain(PHP_VERSION);
})->with([
    'no token' => [[]],
    'wrong token' => [['X-Health-Token' => 'wrong']],
]);

test('with the token the response carries meta with exactly these keys', function () {
    config(['ops.client_id' => 'acme', 'ops.release' => 'abc1234']);

    $meta = $this->get('/health/ready', readinessDetails())->assertOk()->json('meta');

    expect(array_keys($meta))->toBe([
        'client', 'release', 'starter_version', 'php', 'laravel',
        'backup_age_hours', 'scheduler_heartbeat_age_seconds', 'disk_free_percent',
    ])
        ->and($meta['client'])->toBe('acme')
        ->and($meta['release'])->toBe('abc1234')
        ->and($meta['php'])->toBe(PHP_VERSION)
        ->and($meta['laravel'])->toBe(app()->version())
        ->and($meta['scheduler_heartbeat_age_seconds'])->toBeInt()->toBeGreaterThanOrEqual(0)
        ->and($meta['disk_free_percent'])->toBeInt()->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100);
});

test('meta shows the backup age and leaves unknown values null', function () {
    $this->freezeSecond();

    $file = storage_path('framework/testing/readiness-backup');
    File::ensureDirectoryExists(dirname($file));
    File::put($file, now()->subMinutes(90)->toIso8601String());
    config(['ops.backup.status_file' => $file, 'ops.client_id' => null, 'ops.release' => null]);

    $meta = $this->get('/health/ready', readinessDetails())->json('meta');

    expect($meta['backup_age_hours'])->toBe(1.5)
        ->and($meta['client'])->toBeNull()
        ->and($meta['release'])->toBeNull();

    File::delete($file);
    config(['ops.backup.status_file' => null]);

    expect($this->get('/health/ready', readinessDetails())->json('meta.backup_age_hours'))->toBeNull();
});

test('meta never contains hostnames, paths or config values', function () {
    config([
        'app.url' => 'https://secret-host.example',
        'database.connections.sqlite.database' => '/srv/secret-host.example/db.sqlite',
        'ops.alerts.webhook_url' => 'https://hooks.example/secret-webhook',
    ]);

    $meta = json_encode($this->get('/health/ready', readinessDetails())->json('meta'), JSON_THROW_ON_ERROR);

    expect($meta)->not->toContain('secret-host')
        ->and($meta)->not->toContain('secret-webhook')
        ->and($meta)->not->toContain('synthetic-health-token')
        ->and($meta)->not->toContain(base_path());
});

test('meta does not change the HTTP status', function () {
    config([
        'database.connections.unreachable' => [
            'driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'none',
            'username' => 'none', 'password' => '', 'options' => [PDO::ATTR_TIMEOUT => 1],
        ],
        'ops.health.database_connection' => 'unreachable',
    ]);

    $this->get('/health/ready', readinessDetails())
        ->assertServiceUnavailable()
        ->assertJsonPath('status', 'fail')
        ->assertJsonStructure(['meta' => ['php', 'laravel']]);
});
