<?php

use App\Actions\Roles\SaveRole;
use App\Actions\Users\AssignUserRole;
use App\Actions\Users\CreateUser;
use App\Data\Admin\Roles\RoleFormData;
use App\Enums\UserRole;
use App\Mail\OpsAlertMail;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

/** @return list<array<string, mixed>> */
function securityEvents(): array
{
    $path = (string) config('logging.channels.security.path');

    return File::exists($path)
        ? array_map(fn (string $line): array => json_decode($line, true)['context'], array_filter(explode("\n", File::get($path))))
        : [];
}

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->log = storage_path('logs/security-test-'.Str::random(8).'.log');
    config([
        'logging.channels.security.path' => $this->log,
        'ops.alerts.mail_to' => 'ops@example.test',
        'ops.alerts.webhook_url' => 'https://alerts.example.test/hook',
        'ops.alerts.webhook_format' => 'json',
        'ops.client_id' => 'synthetic-client',
        'ops.release' => 'release-1',
    ]);
    Mail::fake();
    Http::fake();
});

afterEach(fn () => File::delete($this->log));

it('records and alerts when a user gains the administrator role', function () {
    $actor = User::factory()->create();
    $actor->assignRole(UserRole::Admin->value);
    $user = User::factory()->create(['email' => 'secret-person@example.test']);

    app(AssignUserRole::class)->handle($user, UserRole::Admin->value, $actor);

    $events = securityEvents();
    expect($events)->toHaveCount(1);
    expect($events[0])->toMatchArray([
        'type' => 'admin.role_changed',
        'severity' => 'high',
        'outcome' => 'success',
        'application_id' => 'synthetic-client',
        'environment' => 'testing',
        'release_id' => 'release-1',
        'planned' => false,
        'actor' => ['type' => 'user', 'id' => $actor->id],
        'details' => ['subject_user_id' => $user->id, 'from' => null, 'to' => 'admin'],
    ]);
    expect(Str::isUlid($events[0]['event_id']))->toBeTrue()
        ->and($events[0]['correlation_id'])->not->toBeEmpty()
        ->and($events[0]['occurred_at'])->toEndWith('Z')
        ->and(File::get($this->log))->not->toContain('secret-person');
    Mail::assertSent(OpsAlertMail::class, 1);
    Http::assertSent(fn (Request $request): bool => $request['event'] === 'ops.security.admin.role_changed');
});

it('ignores role changes that do not involve an administrator', function () {
    app(AssignUserRole::class)->handle(User::factory()->create(), UserRole::Editor->value, null);

    expect(securityEvents())->toBe([]);
    Mail::assertNothingSent();
});

it('records nothing when the role change is rolled back', function () {
    try {
        DB::transaction(function () {
            app(AssignUserRole::class)->handle(User::factory()->create(), UserRole::Admin->value, null);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(securityEvents())->toBe([]);
});

it('records a new administrator account', function () {
    app(CreateUser::class)->handle(null, 'Synthetic', 'new-admin@example.test', UserRole::Admin->value);

    expect(securityEvents()[0])->toMatchArray(['type' => 'admin.created', 'actor' => ['type' => 'console', 'id' => null]]);
});

it('alerts when an administrator turns two-factor authentication off, not for others', function () {
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);

    event(new TwoFactorAuthenticationDisabled(User::factory()->create()));
    event(new TwoFactorAuthenticationDisabled($admin));

    expect(securityEvents())->toHaveCount(1)
        ->and(securityEvents()[0]['type'])->toBe('admin.mfa_disabled');
    Mail::assertSent(OpsAlertMail::class, 1);
});

it('marks events of an announced maintenance window but still alerts', function () {
    config(['ops.security.planned_until' => now()->addHour()->toIso8601String()]);

    app(AssignUserRole::class)->handle(User::factory()->create(), UserRole::Admin->value, null);

    expect(securityEvents()[0]['planned'])->toBeTrue();
    Mail::assertSent(OpsAlertMail::class, 1);
});

it('records a stale backup and a failed one', function () {
    $status = storage_path('framework/testing/backup-'.Str::random(8));
    File::ensureDirectoryExists($status);
    config(['ops.backup.status_file' => $status.'/last-success', 'ops.backup.max_age_hours' => 26]);

    File::put($status.'/last-success', now()->subHours(30)->toIso8601String());
    $this->artisan('ops:check-backup')->assertFailed();

    File::put($status.'/last-success', now()->subHours(2)->toIso8601String());
    File::put($status.'/last-failure', now()->subHour()->toIso8601String());
    $this->artisan('ops:check-backup')->assertFailed();

    expect(array_column(securityEvents(), 'type'))->toBe(['backup.stale', 'backup.failed']);
    Mail::assertSent(OpsAlertMail::class, 2);
    File::deleteDirectory($status);
});

it('accepts a backup that succeeded after a failure', function () {
    $status = storage_path('framework/testing/backup-'.Str::random(8));
    File::ensureDirectoryExists($status);
    config(['ops.backup.status_file' => $status.'/last-success']);
    File::put($status.'/last-failure', now()->subHours(3)->toIso8601String());
    File::put($status.'/last-success', now()->subHour()->toIso8601String());

    $this->artisan('ops:check-backup')->assertSuccessful();

    expect(securityEvents())->toBe([]);
    File::deleteDirectory($status);
});

/** A role made in the panel, saved through the real action. */
function securityRole(User $actor, string $name, array $permissions): Role
{
    return app(SaveRole::class)->handle($actor, null, $name, $permissions);
}

function securityAdministrator(): User
{
    $admin = User::factory()->create();
    $admin->assignRole(UserRole::Admin->value);

    return $admin;
}

it('treats a panel role that manages accounts like the administrator role', function () {
    $actor = securityAdministrator();
    $role = securityRole($actor, 'Synthetic support', ['users.update']);
    File::delete($this->log);
    $user = User::factory()->create();

    app(AssignUserRole::class)->handle($user, $role->name, $actor);
    app(AssignUserRole::class)->handle($user, null, $actor);
    $created = app(CreateUser::class)->handle($actor, 'Synthetic', 'privileged@example.test', $role->name);
    event(new TwoFactorAuthenticationDisabled($created->fresh()));

    expect(array_column(securityEvents(), 'type'))
        ->toBe(['admin.role_changed', 'admin.role_changed', 'admin.created', 'admin.mfa_disabled']);
    expect(securityEvents()[0]['details']['to'])->toBe('custom:'.$role->id)
        ->and(File::get($this->log))->not->toContain('Synthetic support');
});

it('ignores a panel role without power over accounts', function () {
    $actor = securityAdministrator();
    $role = securityRole($actor, 'Synthetic writers', ['articles.update']);

    app(AssignUserRole::class)->handle(User::factory()->create(), $role->name, $actor);

    expect(securityEvents())->toBe([]);
});

it('records when a panel role gains or loses power over accounts', function () {
    $actor = securityAdministrator();
    $role = securityRole($actor, 'Synthetic writers', ['articles.update']);
    expect(securityEvents())->toBe([]);

    $role = app(SaveRole::class)->handle($actor, $role, $role->name, ['articles.update', 'roles.manage'], RoleFormData::versionOf($role));
    app(SaveRole::class)->handle($actor, $role, $role->name, ['articles.update'], RoleFormData::versionOf($role));

    $events = securityEvents();
    expect(array_column($events, 'type'))->toBe(['role.privileges_changed', 'role.privileges_changed'])
        ->and($events[0]['details'])->toBe(['role_id' => $role->id, 'granted' => 'roles.manage', 'revoked' => ''])
        ->and($events[1]['details'])->toBe(['role_id' => $role->id, 'granted' => '', 'revoked' => 'roles.manage'])
        ->and($events[0]['actor'])->toBe(['type' => 'user', 'id' => $actor->id]);
});
