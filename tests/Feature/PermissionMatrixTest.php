<?php

use App\Actions\Users\AssignUserRole;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;

/**
 * @return list<string>
 */
function permissionNames(UserRole $role): array
{
    return collect($role->permissions())->map(fn (Permission $permission): string => $permission->value)->sort()->values()->all();
}

test('every role has exactly the permissions of its matrix', function (UserRole $role) {
    $granted = Role::findByName($role->value)->permissions()->pluck('name')->sort()->values()->all();

    expect($granted)->toBe(permissionNames($role));
})->with(UserRole::cases());

test('the administrator has every permission except the reserved ones', function () {
    $granted = Role::findByName(UserRole::Admin->value)->permissions()->pluck('name')->all();

    expect($granted)->toEqualCanonicalizing(array_diff(
        array_column(Permission::cases(), 'value'),
        array_column(Permission::reserved(), 'value'),
    ));
});

test('no role has the reserved permission', function () {
    $stored = PermissionModel::findByName(Permission::ThemesAdvanced->value);

    expect(Permission::reserved())->toBe([Permission::ThemesAdvanced])
        ->and($stored->roles()->count())->toBe(0)
        ->and(User::factory()->admin()->create()->hasPermission(Permission::ThemesAdvanced))->toBeFalse();
});

test('the seeder and the sync migration keep a reserved permission given to an account', function () {
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);

    $this->seed(RolePermissionSeeder::class);
    (require database_path('migrations/2026_12_23_100100_sync_advanced_themes_permission.php'))->up();

    expect($holder->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeTrue()
        ->and(PermissionModel::findByName(Permission::ThemesAdvanced->value)->roles()->count())->toBe(0);
});

test('a role change leaves a reserved permission of the account alone', function (?string $role) {
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);

    app(AssignUserRole::class)->handle($holder, $role, null);

    expect($holder->fresh()->hasDirectPermission(Permission::ThemesAdvanced->value))->toBeTrue();
})->with(['another role' => 'editor', 'no role' => null]);

test('a permission that does not exist is denied', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->hasPermission('pages.nonexistent'))->toBeFalse()
        ->and($admin->hasPermission(Permission::PagesDelete))->toBeTrue();
});

test('an account without a role has no permission', function () {
    $user = User::factory()->create();

    expect($user->hasPermission(Permission::PanelAccess))->toBeFalse()
        ->and($user->panelRole())->toBeNull();
});

test('the seeder repairs a drifted role and stays idempotent', function () {
    $editor = Role::findByName(UserRole::Editor->value);
    $editor->revokePermissionTo(Permission::PagesCreate->value);

    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    expect($editor->fresh()->permissions()->pluck('name')->sort()->values()->all())->toBe(permissionNames(UserRole::Editor))
        ->and(PermissionModel::query()->count())->toBe(count(Permission::cases()));
});

test('a generated resource grants its permissions per role', function () {
    config(['permissions.resources' => ['widgets' => ['owned' => true, 'export' => true]]]);

    $this->seed(RolePermissionSeeder::class);

    $admin = Role::findByName(UserRole::Admin->value);
    $editor = Role::findByName(UserRole::Editor->value);
    $viewer = Role::findByName(UserRole::Viewer->value);

    expect($admin->hasPermissionTo('widgets.export'))->toBeTrue()
        ->and($editor->hasPermissionTo('widgets.delete'))->toBeTrue()
        ->and($editor->hasPermissionTo('widgets.export'))->toBeFalse()
        ->and($viewer->hasPermissionTo('widgets.view'))->toBeTrue()
        ->and($viewer->hasPermissionTo('widgets.update'))->toBeFalse();
});

test('a resource nobody owns is not deletable by an editor', function () {
    config(['permissions.resources' => ['gadgets' => ['owned' => false, 'export' => false]]]);

    $this->seed(RolePermissionSeeder::class);

    $editor = User::factory()->editor()->create();

    expect($editor->hasPermission('gadgets.delete'))->toBeFalse()
        ->and($editor->hasPermission('gadgets.update'))->toBeTrue();
});

test('assigning a role replaces the previous one', function () {
    $user = User::factory()->admin()->create();

    app(AssignUserRole::class)->handle($user, UserRole::Editor->value, null);

    expect($user->fresh()->panelRole())->toBe(UserRole::Editor)
        ->and($user->fresh()->getRoleNames()->all())->toBe([UserRole::Editor->value]);
});

test('the local environment follows the role too', function () {
    app()->detectEnvironment(fn (): string => 'local');

    expect(User::factory()->viewer()->create()->hasPermission(Permission::PagesUpdate))->toBeFalse()
        ->and(User::factory()->create()->hasPermission(Permission::PanelAccess))->toBeFalse()
        ->and(User::factory()->admin()->create()->hasPermission(Permission::PagesUpdate))->toBeTrue();
});

/**
 * A queue worker lives longer than the cache of the matrix, and the package
 * keeps the matrix in memory, so every job has to read it again.
 */
test('a queued job sees a permission revoked since the worker loaded the matrix', function () {
    $user = User::factory()->editor()->create();
    expect($user->hasPermission(Permission::PagesUpdate))->toBeTrue();

    // Revoked by another process: the database and the shared cache change,
    // the memory of this one does not.
    DB::table('role_has_permissions')
        ->where('permission_id', PermissionModel::findByName(Permission::PagesUpdate->value)->id)
        ->delete();
    Cache::forget(config('permission.cache.key'));
    expect(User::query()->findOrFail($user->id)->hasPermission(Permission::PagesUpdate))->toBeTrue();

    $userId = $user->id;
    dispatch(function () use ($userId): void {
        Cache::put('seen-by-job', User::query()->findOrFail($userId)->hasPermission(Permission::PagesUpdate));
    })->onConnection('sync');

    expect(Cache::get('seen-by-job'))->toBeFalse();
});

test('the migration takes the reserved permission from the roles and leaves it to accounts', function () {
    $reserved = Permission::ThemesAdvanced->value;
    Role::findByName('admin')->givePermissionTo($reserved);
    $administrator = User::factory()->admin()->create();
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo($reserved);
    expect($administrator->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeTrue();

    (require database_path('migrations/2026_12_23_100100_sync_advanced_themes_permission.php'))->up();

    expect(Role::findByName('admin')->hasPermissionTo($reserved))->toBeFalse()
        ->and($administrator->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeFalse()
        ->and($holder->fresh()->hasDirectPermission($reserved))->toBeTrue()
        ->and($holder->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeTrue();
});
