<?php

use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission as PermissionModel;

test('the command grants and revokes it', function () {
    $user = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $arguments = ['email' => $user->email, 'permission' => 'themes.advanced'];
    // Fills the permission cache of the process.
    expect($user->hasPermission(Permission::ThemesAdvanced))->toBeFalse();

    $this->artisan('app:user-permission', $arguments)
        ->expectsOutput(sprintf('Permission "themes.advanced" granted to %s.', $user->email))
        ->assertExitCode(Command::SUCCESS);

    expect($user->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeTrue()
        ->and($user->fresh()->role)->toBe('admin')
        ->and($other->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeFalse();

    $this->artisan('app:user-permission', [...$arguments, '--revoke' => true])
        ->expectsOutput(sprintf('Permission "themes.advanced" revoked from %s.', $user->email))
        ->assertExitCode(Command::SUCCESS);

    expect($user->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeFalse();

    $entries = AuditLog::query()->where('action', AuditAction::UserPermissionChanged)->orderBy('id')->get();
    expect($entries)->toHaveCount(2)
        ->and($entries[0]->actor_id)->toBeNull()
        ->and($entries[0]->subject_id)->toBe($user->id)
        ->and($entries[0]->changes)->toEqual(['permission' => ['old' => null, 'new' => 'themes.advanced']])
        ->and($entries[1]->changes)->toEqual(['permission' => ['old' => 'themes.advanced', 'new' => null]]);
});

test('a repeated command changes and records nothing', function () {
    $user = User::factory()->create();
    $arguments = ['email' => $user->email, 'permission' => 'themes.advanced'];

    $this->artisan('app:user-permission', [...$arguments, '--revoke' => true])->assertSuccessful();
    expect(AuditLog::query()->count())->toBe(0);

    $this->artisan('app:user-permission', $arguments)->assertSuccessful();
    $this->artisan('app:user-permission', $arguments)->assertSuccessful();

    expect(AuditLog::query()->count())->toBe(1)
        ->and($user->fresh()->permissions()->pluck('name')->all())->toBe(['themes.advanced']);
});

test('the command refuses an ordinary permission', function (string $permission, bool $isRevoked) {
    $user = User::factory()->create();
    $user->givePermissionTo('tags.view_any');

    $this->artisan('app:user-permission', ['email' => $user->email, 'permission' => $permission, '--revoke' => $isRevoked])
        ->expectsOutput(sprintf('Unknown permission "%s". Allowed values: themes.advanced.', $permission))
        ->assertExitCode(Command::INVALID);

    expect($user->fresh()->permissions()->pluck('name')->all())->toBe(['tags.view_any'])
        ->and(AuditLog::query()->count())->toBe(0);
})->with([
    'ordinary' => ['users.update', false],
    'ordinary, revoked' => ['tags.view_any', true],
    'unknown' => ['themes.everything', false],
    'another letter case' => ['Themes.Advanced', false],
]);

test('the command rejects an unknown e-mail address', function () {
    $this->artisan('app:user-permission', ['email' => 'missing@example.com', 'permission' => 'themes.advanced'])
        ->expectsOutput('No user found with e-mail "missing@example.com".')
        ->assertExitCode(Command::FAILURE);

    expect(AuditLog::query()->count())->toBe(0);
});

test('a grant the role leaves without effect is named', function (?string $role, bool $isUsable) {
    $user = User::factory()->create();
    if ($role !== null) {
        $user->assignRole($role);
    }
    $warning = 'The account cannot use it yet: its role does not include "site_settings.update".';
    $command = $this->artisan('app:user-permission', ['email' => $user->email, 'permission' => 'themes.advanced']);

    $isUsable ? $command->doesntExpectOutput($warning) : $command->expectsOutput($warning);
    $command->assertExitCode(Command::SUCCESS)->run();

    // Taking it away needs no warning.
    $this->artisan('app:user-permission', ['email' => $user->email, 'permission' => 'themes.advanced', '--revoke' => true])
        ->doesntExpectOutput($warning)
        ->assertExitCode(Command::SUCCESS);
})->with([
    'administrator' => ['admin', true],
    'editor' => ['editor', false],
    'no role' => [null, false],
]);

test('a permission missing from the database asks for the migrations', function (bool $isRevoked) {
    $user = User::factory()->admin()->create();
    PermissionModel::findByName('themes.advanced')->delete();

    $this->artisan('app:user-permission', ['email' => $user->email, 'permission' => 'themes.advanced', '--revoke' => $isRevoked])
        ->expectsOutput('The permission "themes.advanced" is not in the database yet. Run the migrations first: php artisan migrate')
        ->assertExitCode(Command::FAILURE);

    expect(AuditLog::query()->count())->toBe(0);
})->with([false, true]);
