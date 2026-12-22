<?php

use App\Actions\Users\AssignUserRole;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;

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

test('the administrator has every permission of the closed set', function () {
    $granted = Role::findByName(UserRole::Admin->value)->permissions()->pluck('name')->sort()->values()->all();

    expect($granted)->toBe(collect(Permission::cases())->map(fn (Permission $permission): string => $permission->value)->sort()->values()->all());
});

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
