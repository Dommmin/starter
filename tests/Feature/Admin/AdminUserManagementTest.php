<?php

use App\Actions\Users\AssignUserRole;
use App\Actions\Users\CreateUser;
use App\Actions\Users\DeleteUser;
use App\Actions\Users\UpdateUser;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountInvitation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission as StoredPermission;
use Tests\TestCase;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
    Notification::fake();
});

/**
 * Act as the given user with a recently confirmed password.
 */
function confirmedAs(User $user): TestCase
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

test('editors and users without a role cannot manage accounts and change nothing', function (User $actor) {
    $target = User::factory()->editor()->create(['name' => 'Target']);
    $before = User::query()->count();

    confirmedAs($actor)->get(route('admin.users.create'))->assertForbidden();
    confirmedAs($actor)->post(route('admin.users.store'), [
        'name' => 'Intruder', 'email' => 'intruder@example.com', 'role' => 'admin',
    ])->assertForbidden();
    confirmedAs($actor)->get(route('admin.users.edit', $target))->assertForbidden();
    confirmedAs($actor)->put(route('admin.users.update', $target), [
        'updated_at' => $target->updated_at->toIso8601String(),
        'name' => 'Changed', 'email' => $target->email, 'role' => 'admin',
    ])->assertForbidden();
    confirmedAs($actor)->delete(route('admin.users.destroy', $target))->assertForbidden();

    expect(User::query()->count())->toBe($before)
        ->and($target->refresh()->name)->toBe('Target')
        ->and($target->role)->toBe(UserRole::Editor->value)
        ->and(AuditLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'editor' => fn () => User::factory()->editor()->create(),
    'no role' => fn () => User::factory()->create(),
]);

test('mutations require a recently confirmed password', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->withHeaders(['X-Inertia' => 'true'])
        ->post(route('admin.users.store'), ['name' => 'New', 'email' => 'new@example.com', 'role' => ''])
        ->assertStatus(423)
        ->assertHeader('X-Password-Confirmation-Required', 'true');

    expect(User::query()->where('email', 'new@example.com')->exists())->toBeFalse();
});

test('the list exposes the role, marks the own account and allows creating', function () {
    $admin = User::factory()->admin()->create(['name' => 'Alice']);
    User::factory()->editor()->create(['name' => 'Bob']);

    $this->actingAs($admin)->get(route('admin.users.index', ['sort' => 'name', 'direction' => 'asc']))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('items.0.name', 'Alice')
            ->where('items.0.role', 'admin')
            ->where('items.0.isSelf', true)
            ->where('items.1.role', 'editor')
            ->where('items.1.isSelf', false)
            ->where('can.create', true)
        );
});

test('an administrator creates an editor who receives a set-password invitation', function () {
    $admin = User::factory()->admin()->create();

    $response = confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'New Editor',
        'email' => 'editor@example.com',
        'role' => 'editor',
    ]);

    $user = User::query()->where('email', 'editor@example.com')->sole();
    $response->assertRedirect(route('admin.users.edit', $user));

    expect($user->role)->toBe(UserRole::Editor->value)
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->password)->not->toBeEmpty();

    Notification::assertSentTo($user, AccountInvitation::class, function (AccountInvitation $notification) use ($user): bool {
        $mail = $notification->toMail($user);
        $query = parse_url((string) $mail->actionUrl, PHP_URL_QUERY);
        parse_str((string) $query, $params);
        $token = basename((string) parse_url((string) $mail->actionUrl, PHP_URL_PATH));

        return str_contains((string) $mail->actionUrl, '/reset-password/')
            && ($params['email'] ?? null) === 'editor@example.com'
            && Password::broker()->tokenExists($user, $token);
    });

    $audit = AuditLog::query()->where('action', AuditAction::UserCreated->value)->sole();
    expect($audit->actor_id)->toBe($admin->id)
        ->and($audit->changes['role'])->toEqual(['old' => null, 'new' => 'editor'])
        ->and($audit->changes['email'])->toEqual(['redacted' => true]);
});

test('an account without a role can be created and duplicates or unknown roles are rejected', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['email' => 'taken@example.com']);

    confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'Reader', 'email' => 'reader@example.com', 'role' => '',
    ])->assertSessionHasNoErrors();
    expect(User::query()->where('email', 'reader@example.com')->sole()->role)->toBeNull();

    confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'Dup', 'email' => 'taken@example.com', 'role' => '',
    ])->assertSessionHasErrors('email');

    confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'Root', 'email' => 'root@example.com', 'role' => 'superadmin',
    ])->assertSessionHasErrors('role');

    expect(User::query()->where('email', 'root@example.com')->exists())->toBeFalse();
});

test('an administrator updates another account; a new email must be verified again', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->editor()->create(['email' => 'old@example.com']);

    confirmedAs($admin)->put(route('admin.users.update', $user), [
        'updated_at' => $user->updated_at->toIso8601String(),
        'name' => 'Renamed',
        'email' => 'new@example.com',
        'role' => 'admin',
    ])->assertRedirect(route('admin.users.edit', $user));

    $user->refresh();
    expect($user->name)->toBe('Renamed')
        ->and($user->email)->toBe('new@example.com')
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->role)->toBe(UserRole::Admin->value);

    Notification::assertSentTo($user, VerifyEmail::class);
    expect(AuditLog::query()->orderBy('id')->pluck('action')->map->value->all())
        ->toBe([AuditAction::UserUpdated->value, AuditAction::UserRoleChanged->value]);
});

test('administrators cannot change their own role but can edit their name', function () {
    $admin = User::factory()->admin()->create(['name' => 'Me']);

    confirmedAs($admin)->put(route('admin.users.update', $admin), [
        'updated_at' => $admin->updated_at->toIso8601String(),
        'name' => 'Me', 'email' => $admin->email, 'role' => 'editor',
    ])->assertSessionHasErrors('role');
    expect($admin->refresh()->role)->toBe(UserRole::Admin->value);

    confirmedAs($admin)->put(route('admin.users.update', $admin), [
        'updated_at' => $admin->updated_at->toIso8601String(),
        'name' => 'Still me', 'email' => $admin->email, 'role' => 'admin',
    ])->assertSessionHasNoErrors();
    expect($admin->refresh()->name)->toBe('Still me');

    $this->actingAs($admin)->get(route('admin.users.edit', $admin))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->component('admin/users/edit', false)
            ->where('can.changeRole', false)
            ->where('can.delete', false)
        );
});

test('a stale form version is rejected as a conflict without changes', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->editor()->create(['name' => 'Original', 'updated_at' => now()]);

    confirmedAs($admin)->put(route('admin.users.update', $user), [
        'updated_at' => now()->subMinute()->toIso8601String(),
        'name' => 'Changed', 'email' => $user->email, 'role' => 'editor',
    ])->assertSessionHasErrors('conflict');

    expect($user->refresh()->name)->toBe('Original');
});

test('an administrator deletes another account; authored content keeps a null author', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->editor()->create();
    $page = Page::factory()->create(['created_by' => $user->id]);

    confirmedAs($admin)->delete(route('admin.users.destroy', $user))
        ->assertRedirect(route('admin.users.index'));

    expect(User::query()->whereKey($user->id)->exists())->toBeFalse()
        ->and($page->refresh()->created_by)->toBeNull()
        ->and(AuditLog::query()->where('action', AuditAction::UserDeleted->value)->sole()->changes)
        ->toEqual(['role' => ['old' => 'editor', 'new' => null]]);
});

test('administrators cannot delete their own account from the panel', function () {
    $admin = User::factory()->admin()->create();

    confirmedAs($admin)->delete(route('admin.users.destroy', $admin))->assertForbidden();

    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue();
});

test('an administrator without it cannot edit the account that has it', function () {
    $holder = User::factory()->admin()->create(['name' => 'Integrator', 'email' => 'integrator@example.com']);
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);
    $admin = User::factory()->admin()->create();
    $form = [
        'updated_at' => $holder->updated_at->toIso8601String(),
        'name' => 'Integrator', 'email' => 'integrator@example.com', 'role' => 'admin',
    ];
    $before = $holder->fresh()->getAttributes();

    confirmedAs($admin)->get(route('admin.users.edit', $holder))->assertForbidden();
    // Renamed, taken over through the e-mail address, demoted, left without a role.
    foreach ([['name' => 'Changed'], ['email' => 'client@example.com'], ['role' => 'editor'], ['role' => null]] as $change) {
        confirmedAs($admin)->put(route('admin.users.update', $holder), [...$form, ...$change])->assertForbidden();
    }
    confirmedAs($admin)->delete(route('admin.users.destroy', $holder))->assertForbidden();
    expect(fn () => app(AssignUserRole::class)->handle($holder, 'editor', $admin))->toThrow(AuthorizationException::class);

    expect($holder->fresh()->getAttributes())->toBe($before)
        ->and($holder->fresh()->role)->toBe('admin')
        ->and($holder->fresh()->hasPermission(Permission::ThemesAdvanced))->toBeTrue()
        ->and(AuditLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

test('the account with the reserved permission still manages accounts and roles', function () {
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);
    $admin = User::factory()->admin()->create();

    confirmedAs($holder)->put(route('admin.users.update', $admin), [
        'updated_at' => $admin->updated_at->toIso8601String(),
        'name' => 'Client', 'email' => $admin->email, 'role' => 'editor',
    ])->assertSessionHasNoErrors();
    confirmedAs($holder)->post(route('admin.roles.store'), ['name' => 'Shop', 'permissions' => ['tags.view_any']])
        ->assertSessionHasNoErrors();
    confirmedAs($holder)->delete(route('admin.users.destroy', $admin))->assertSessionHasNoErrors();

    expect(User::query()->whereKey($admin->id)->exists())->toBeFalse()
        ->and(Role::query()->where('name', 'Shop')->exists())->toBeTrue();
});

test('the last administrator can be neither demoted nor deleted', function () {
    // Direct grants let an account without the administrator role reach the
    // only account that holds it, so the guard is what refuses the change.
    $actor = User::factory()->create();
    $actor->givePermissionTo(Role::findByName(UserRole::Admin->value)->permissions);
    $onlyAdmin = User::factory()->admin()->create();

    confirmedAs($actor)->put(route('admin.users.update', $onlyAdmin), [
        'updated_at' => $onlyAdmin->updated_at->toIso8601String(),
        'name' => $onlyAdmin->name, 'email' => $onlyAdmin->email, 'role' => 'editor',
    ])->assertSessionHasErrors(['role' => __('admin.users.lastAdministrator')]);

    confirmedAs($actor)->delete(route('admin.users.destroy', $onlyAdmin))
        ->assertSessionHasErrors(['user' => __('admin.users.lastAdministrator')]);

    expect($onlyAdmin->refresh()->role)->toBe(UserRole::Admin->value)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('a created account can set its password through the invitation link', function () {
    $admin = User::factory()->admin()->create();

    confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'Invited', 'email' => 'invited@example.com', 'role' => 'editor',
    ]);
    $user = User::query()->where('email', 'invited@example.com')->sole();
    $token = Password::broker()->createToken($user);

    auth()->logout();
    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'invited@example.com',
        'password' => 'a-Strong-password-2026!',
        'password_confirmation' => 'a-Strong-password-2026!',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('a-Strong-password-2026!', $user->refresh()->password))->toBeTrue();
});

/**
 * A role made in the panel.
 *
 * @param  list<string>  $permissions
 */
function customRole(string $name, array $permissions = []): Role
{
    $role = Role::create(['name' => $name]);
    $role->syncPermissions(['panel.access', ...$permissions]);

    return $role;
}

/**
 * An account that manages accounts and reads tags, and holds nothing else.
 */
function accountManager(): User
{
    return User::factory()->create()->assignRole(customRole('Manager', [
        'users.view_any', 'users.create', 'users.update', 'users.delete', 'tags.view_any',
    ]));
}

/**
 * @return array<string, mixed>
 */
function accountForm(User $user, array $overrides = []): array
{
    return [
        'updated_at' => $user->updated_at->toIso8601String(),
        'name' => $user->name,
        'email' => $user->email,
        'role' => $user->role ?? '',
        ...$overrides,
    ];
}

/** The role name is not resolved as an id or a list by spatie. */
test('a custom role is assigned from the user form', function (string $roleName) {
    $admin = User::factory()->admin()->create();
    customRole($roleName, ['tags.view_any']);

    confirmedAs($admin)->post(route('admin.users.store'), [
        'name' => 'Seller', 'email' => 'seller@example.com', 'role' => $roleName,
    ])->assertSessionHasNoErrors();
    $user = User::query()->where('email', 'seller@example.com')->sole();

    expect($user->role)->toBe($roleName)
        ->and($user->roleLabel)->toBe($roleName)
        ->and($user->panelRole())->toBeNull();

    confirmedAs($admin)->put(route('admin.users.update', $user), accountForm($user, ['role' => '']))
        ->assertSessionHasNoErrors();
    expect($user->refresh()->role)->toBeNull();

    confirmedAs($admin)->put(route('admin.users.update', $user), accountForm($user, ['role' => $roleName]))
        ->assertSessionHasNoErrors();
    expect($user->refresh()->role)->toBe($roleName)
        ->and(AuditLog::query()->where('action', AuditAction::UserRoleChanged)->latest('id')->first()->changes['role'])
        ->toEqual(['old' => null, 'new' => $roleName]);
})->with(['Sklep', '9d0b6c1e-7f7a-4a53-9c2e-1f0f3f6f9a11']);

test('an actor cannot assign a role broader than their own', function (string $roleName) {
    $manager = accountManager();
    customRole('Editors of pages', ['pages.view_any']);
    $target = User::factory()->create(['name' => 'Target']);

    confirmedAs($manager)->put(route('admin.users.update', $target), accountForm($target, [
        'name' => 'Changed', 'email' => 'changed@example.com', 'role' => $roleName,
    ]))->assertSessionHasErrors(['role' => __('admin.users.roleNotAllowed')]);
    confirmedAs($manager)->post(route('admin.users.store'), [
        'name' => 'New', 'email' => 'new@example.com', 'role' => $roleName,
    ])->assertSessionHasErrors(['role' => __('admin.users.roleNotAllowed')]);

    expect($target->refresh()->role)->toBeNull()
        ->and($target->name)->toBe('Target')
        ->and($target->email)->not->toBe('changed@example.com')
        ->and(User::query()->where('email', 'new@example.com')->exists())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with(['admin', 'editor', 'Editors of pages']);

test('a permission left outside the closed set still has to be held to assign its role', function () {
    StoredPermission::create(['name' => 'legacy.view_any']);
    customRole('Legacy', ['legacy.view_any']);
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    confirmedAs($admin)->put(route('admin.users.update', $target), accountForm($target, ['role' => 'Legacy']))
        ->assertSessionHasErrors(['role' => __('admin.users.roleNotAllowed')]);

    expect($target->refresh()->role)->toBeNull();
});

test('an actor cannot edit or delete an account with more permissions', function (Closure $stronger) {
    $manager = accountManager();
    $target = $stronger();
    $email = $target->email;

    confirmedAs($manager)->get(route('admin.users.edit', $target))->assertForbidden();
    confirmedAs($manager)->put(route('admin.users.update', $target), accountForm($target, ['email' => 'taken-over@example.com']))
        ->assertForbidden();
    confirmedAs($manager)->delete(route('admin.users.destroy', $target))->assertForbidden();

    expect($target->refresh()->email)->toBe($email)
        ->and($target->email_verified_at)->not->toBeNull()
        ->and(AuditLog::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'administrator' => [fn () => User::factory()->admin()->create()],
    'custom role' => [fn () => User::factory()->create()->assignRole(customRole('Pages', ['pages.view_any']))],
    'direct permission' => [fn () => tap(User::factory()->create())->givePermissionTo('pages.view_any')],
    'permission outside the closed set' => [function (): User {
        StoredPermission::create(['name' => 'legacy.view_any']);

        return tap(User::factory()->create())->givePermissionTo('legacy.view_any');
    }],
]);

test('the actions refuse a weaker actor without the routes', function () {
    $manager = accountManager();
    $admin = User::factory()->admin()->create();
    User::factory()->admin()->create();
    $weak = User::factory()->create();
    $version = $admin->updated_at->toIso8601String();

    expect(fn () => app(UpdateUser::class)->handle($manager, $admin, 'X', 'x@example.com', 'admin', $version))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DeleteUser::class)->handle($manager, $admin))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AssignUserRole::class)->handle($admin, null, $manager))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AssignUserRole::class)->handle($weak, 'admin', $manager))->toThrow(ValidationException::class)
        ->and(fn () => app(CreateUser::class)->handle($manager, 'X', 'x@example.com', 'admin'))->toThrow(ValidationException::class)
        ->and(fn () => app(CreateUser::class)->handle($weak, 'X', 'x@example.com', null))->toThrow(AuthorizationException::class);

    expect($admin->refresh()->role)->toBe('admin')
        ->and($weak->refresh()->role)->toBeNull()
        ->and(User::query()->where('email', 'x@example.com')->exists())->toBeFalse()
        ->and(AuditLog::query()->count())->toBe(0);
});

test('an actor edits and deletes an account with the same permissions', function () {
    $manager = accountManager();
    $peer = User::factory()->create()->assignRole('Manager');

    confirmedAs($manager)->put(route('admin.users.update', $peer), accountForm($peer, ['name' => 'Peer']))
        ->assertSessionHasNoErrors();
    confirmedAs($manager)->put(route('admin.users.update', $manager), accountForm($manager, ['name' => 'Myself']))
        ->assertSessionHasNoErrors();
    expect($peer->refresh()->name)->toBe('Peer')
        ->and($manager->refresh()->name)->toBe('Myself');

    confirmedAs($manager)->delete(route('admin.users.destroy', $peer))->assertRedirect();
    expect(User::query()->whereKey($peer->id)->exists())->toBeFalse();
});

test('a role that no longer exists under that exact name is a validation error', function (string $name) {
    customRole('Sklep', ['tags.view_any']);
    Role::findByName('Sklep')->delete();
    customRole('Shop', ['tags.view_any']);
    $admin = User::factory()->admin()->create();
    $target = User::factory()->create();

    confirmedAs($admin)->put(route('admin.users.update', $target), accountForm($target, ['role' => $name]))
        ->assertSessionHasErrors(['role' => __('admin.users.roleMissing')]);

    expect($target->refresh()->role)->toBeNull();
})->with(['deleted' => 'Sklep', 'other letter case' => 'shop', 'list of names' => 'Shop|admin']);

test('the form offers only roles the actor may assign', function () {
    $manager = accountManager();
    customRole('Tag readers', ['tags.view_any']);
    customRole('Pages', ['pages.view_any']);

    $this->actingAs($manager)->get(route('admin.users.create'))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('roles', [
            ['value' => 'Manager', 'label' => 'Manager'],
            ['value' => 'Tag readers', 'label' => 'Tag readers'],
        ]));

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.users.create'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('roles', 6)
            ->where('roles.0', ['value' => 'admin', 'label' => __('admin.users.role.admin')]));
});

test('the user list filters by a custom role and shows its name', function () {
    $admin = User::factory()->admin()->create();
    customRole('Sklep', ['tags.view_any']);
    $seller = User::factory()->create()->assignRole('Sklep');

    $this->actingAs($admin)->get(route('admin.users.index', ['role' => 'Sklep']))->assertInertia(fn (Assert $inertia) => $inertia
        ->has('items', 1)
        ->where('items.0.id', $seller->id)
        ->where('items.0.role', 'Sklep')
        ->where('items.0.roleLabel', 'Sklep')
        ->where('filters.role', 'Sklep')
        ->where('roleOptions.3', ['value' => 'Sklep', 'label' => 'Sklep']));
});

test('each row of the list says what the actor may do with that account', function () {
    $manager = accountManager();
    User::factory()->admin()->create(['name' => 'B admin']);
    User::factory()->create(['name' => 'C reader']);
    $manager->forceFill(['name' => 'A manager'])->save();

    $this->actingAs($manager)->get(route('admin.users.index', ['sort' => 'name', 'direction' => 'asc']))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('items.0.can', ['update' => true, 'delete' => false])
            ->where('items.1.can', ['update' => false, 'delete' => false])
            ->where('items.2.can', ['update' => true, 'delete' => true])
            ->missing('can.update')
            ->missing('can.delete'));
});

test('the rows of the list are decided without a query per account', function () {
    $manager = accountManager();
    customRole('Sklep', ['tags.view_any']);
    User::factory()->create()->assignRole('Sklep');

    $queries = function () use ($manager): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($manager->fresh())->get(route('admin.users.index'))->assertOk();

        return count(DB::getQueryLog());
    };

    $queries();
    $before = $queries();
    User::factory()->count(5)->create()->each->assignRole('Sklep');

    expect($queries())->toBe($before);
});

test('the signed-in account is shared with the name and label of its role', function () {
    $manager = accountManager();

    $this->actingAs($manager)->get(route('admin.users.index'))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('auth.user.role', 'Manager')
        ->where('auth.user.roleLabel', 'Manager'));
});

test('the last administrator cannot be moved to a custom role', function () {
    $onlyAdmin = User::factory()->admin()->create();
    $actor = User::factory()->create();
    $actor->givePermissionTo(Role::findByName(UserRole::Admin->value)->permissions);
    customRole('Sklep', ['tags.view_any']);

    confirmedAs($actor)->put(route('admin.users.update', $onlyAdmin), accountForm($onlyAdmin, ['role' => 'Sklep']))
        ->assertSessionHasErrors(['role' => __('admin.users.lastAdministrator')]);

    expect($onlyAdmin->refresh()->role)->toBe('admin');
});

/**
 * The statements the callback runs, in order.
 *
 * @return list<string>
 */
function statementsOf(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    DB::disableQueryLog();

    return array_column(DB::getQueryLog(), 'query');
}

/**
 * The ids of the first lock of `users` rows of an account change. Keys are
 * written into the statement itself, on every database engine.
 *
 * @param  list<string>  $statements
 * @return list<int>
 */
function lockedAccountIds(array $statements): array
{
    foreach ($statements as $statement) {
        if (preg_match('/from .users. where .users.\..id. in \(([\d, ]+)\) order by .id./', $statement, $found) === 1) {
            return array_map(intval(...), explode(', ', $found[1]));
        }
    }

    return [];
}

/**
 * Whether the statements looked for the holders of the administrator role,
 * as the last-administrator guard does.
 *
 * @param  list<string>  $statements
 */
function lookedForAdministrators(array $statements): bool
{
    return collect($statements)->contains(
        fn (string $statement): bool => preg_match('/from .users. where exists \(select \* from .roles./', $statement) === 1,
    );
}

test('changing an ordinary account locks only the actor and that account', function (Closure $change) {
    $other = User::factory()->admin()->create();
    $actor = User::factory()->admin()->create();
    $target = User::factory()->editor()->create();

    $statements = statementsOf(fn () => $change($actor, $target));

    expect(lockedAccountIds($statements))->toEqualCanonicalizing([$actor->id, $target->id])
        ->and(lookedForAdministrators($statements))->toBeFalse();
})->with([
    'deletion' => [fn (User $actor, User $target) => app(DeleteUser::class)->handle($actor, $target)],
    'role change' => [fn (User $actor, User $target) => app(UpdateUser::class)
        ->handle($actor, $target, $target->name, $target->email, 'viewer', $target->updated_at->toIso8601String())],
]);

test('removing an administrator locks every administrator in one statement, by id', function (Closure $change) {
    $target = User::factory()->admin()->create();
    $bystander = User::factory()->editor()->create();
    $other = User::factory()->admin()->create();
    $actor = User::factory()->admin()->create();

    $statements = statementsOf(fn () => $change($actor, $target));

    expect(lockedAccountIds($statements))->toEqualCanonicalizing([$target->id, $other->id, $actor->id])
        ->and(lookedForAdministrators($statements))->toBeTrue();
})->with([
    'deletion' => [fn (User $actor, User $target) => app(DeleteUser::class)->handle($actor, $target)],
    'demotion' => [fn (User $actor, User $target) => app(UpdateUser::class)
        ->handle($actor, $target, $target->name, $target->email, 'viewer', $target->updated_at->toIso8601String())],
]);

test('the shared account carries neither its roles nor its permissions', function (string $routeName) {
    $manager = accountManager();
    $manager->givePermissionTo('tags.view_any');
    $target = User::factory()->create();

    $this->actingAs($manager)->get(route($routeName, $routeName === 'admin.users.edit' ? $target : []))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('auth.user.role', 'Manager')
            ->missing('auth.user.roles')
            ->missing('auth.user.permissions'));
})->with(['admin.users.index', 'admin.users.create', 'admin.users.edit']);

test('a built-in role is shared with its label in the language of the panel', function () {
    $admin = User::factory()->admin()->create(['admin_locale' => 'pl']);

    $this->actingAs($admin)->get(route('admin.users.index'))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('auth.user.role', 'admin')
        ->where('auth.user.roleLabel', trans('admin.users.role.admin', [], 'pl')));
});

test('the list reads the role names once', function () {
    $admin = User::factory()->admin()->create();

    $statements = statementsOf(fn () => $this->actingAs($admin)->get(route('admin.users.index'))->assertOk());

    expect(array_values(array_filter(
        $statements,
        fn (string $statement): bool => preg_match('/^select .name. from .roles./', $statement) === 1,
    )))->toHaveCount(1);
});
