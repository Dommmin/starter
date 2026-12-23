<?php

use App\Actions\Roles\DeleteRole;
use App\Actions\Roles\SaveRole;
use App\Data\Admin\Menu\AdminMenuGroupData;
use App\Data\Admin\Menu\AdminMenuItemData;
use App\Data\Admin\Roles\RoleFormData;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CustomTheme;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminMenu\BuildAdminMenu;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Checks the component names against the page files. */
const ROLE_PAGES_EXIST = true;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * @param  list<string>  $permissions
 */
function panelRole(string $name, array $permissions): Role
{
    $role = Role::create(['name' => $name]);
    $role->syncPermissions(['panel.access', ...$permissions]);

    return $role;
}

/**
 * An account holding a role of its own with the given permissions.
 *
 * @param  list<string>  $permissions
 */
function accountWith(array $permissions, string $roleName = 'Client'): User
{
    $role = panelRole($roleName, $permissions);

    return User::factory()->create()->assignRole($role);
}

function asConfirmed(User $user): TestCase
{
    return test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
}

/**
 * The form values of a role as the edit screen would send them back.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function roleForm(Role $role, array $overrides = []): array
{
    $role = Role::query()->findOrFail($role->id);

    return [
        'name' => $role->name,
        'permissions' => $role->permissions->pluck('name')->all(),
        'version' => RoleFormData::versionOf($role),
        ...$overrides,
    ];
}

/**
 * @return list<string>
 */
function permissionsOfRole(string $name): array
{
    return Role::findByName($name)->permissions()->pluck('name')->sort()->values()->all();
}

/**
 * @return array<string, list<string>>
 */
function roleMatrix(): array
{
    return Role::query()->orderBy('name')->pluck('name')
        ->mapWithKeys(fn (string $name): array => [$name => permissionsOfRole($name)])
        ->all();
}

/**
 * @return list<string> Ids of the menu entries the user sees, at every level.
 */
function visibleMenuIds(User $user): array
{
    $menu = app(BuildAdminMenu::class)->handle($user);
    $ids = function (array $items) use (&$ids): array {
        return array_merge(...array_map(fn (AdminMenuItemData $item): array => $item->searchOnly ? [] : [$item->id, ...$ids($item->children)], $items), ...[[]]);
    };

    return $ids([...array_merge(...array_map(fn (AdminMenuGroupData $group): array => $group->items, $menu['groups'])), ...$menu['footer']]);
}

test('an administrator creates a role and its holder sees only those entries', function () {
    $admin = User::factory()->admin()->create();

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => '  Tag reader  ', 'permissions' => ['tags.view']])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.roles.edit', Role::findByName('Tag reader')));

    // Listing the section and entering the panel come with any of its permissions.
    expect(permissionsOfRole('Tag reader'))->toBe(['panel.access', 'tags.view', 'tags.view_any']);

    $holder = User::factory()->create()->assignRole('Tag reader')->fresh();

    expect(visibleMenuIds($holder))->toContain('tags')->not->toContain('pages', 'users', 'roles');
    $this->actingAs($holder)->get(route('admin.tags.index'))->assertOk();
    $this->actingAs($holder)->get(route('admin.pages.index'))->assertForbidden();
});

test('an actor cannot grant a permission they lack', function (array $permissions) {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    $before = roleMatrix();

    asConfirmed($client)
        ->post(route('admin.roles.store'), ['name' => 'Intruder', 'permissions' => $permissions])
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before)->and(AuditLog::query()->count())->toBe(0);

    $role = panelRole('Readers', ['tags.view_any']);
    $before = roleMatrix();

    asConfirmed($client)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => $permissions]))
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before)->and(AuditLog::query()->count())->toBe(0);
})->with([
    'another section' => [['tags.view_any', 'users.update']],
    'a higher level of an own section' => [['tags.delete']],
    'another permission of an own section' => [['tags.view']],
    'every permission' => [array_column(Permission::cases(), 'value')],
]);

test('the view permissions added by normalization are checked too', function () {
    $client = accountWith(['roles.manage', 'tags.update']);
    $before = roleMatrix();

    asConfirmed($client)
        ->post(route('admin.roles.store'), ['name' => 'Blind editor', 'permissions' => ['tags.update']])
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before);
});

test('a custom role cannot receive it', function (bool $isHolder) {
    $admin = User::factory()->admin()->create();
    if ($isHolder) {
        $admin->givePermissionTo(Permission::ThemesAdvanced->value);
    }
    $role = panelRole('Readers', ['tags.view_any']);
    $before = roleMatrix();
    $names = ['tags.view_any', Permission::ThemesAdvanced->value];

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => 'Themes', 'permissions' => $names])
        ->assertSessionHasErrors('permissions');
    asConfirmed($admin)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => $names]))
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before)->and(AuditLog::query()->count())->toBe(0);
})->with(['an administrator' => false, 'the holder of the permission' => true]);

test('names outside the closed set are rejected instead of dropped', function () {
    $admin = User::factory()->admin()->create();
    $before = roleMatrix();

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => 'Odd', 'permissions' => ['tags.view_any', 'tags.everything']])
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before);
});

test('a role needs at least one section permission', function (array $permissions) {
    $admin = User::factory()->admin()->create();
    $before = roleMatrix();

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => 'Empty', 'permissions' => $permissions])
        ->assertSessionHasErrors('permissions');

    expect(roleMatrix())->toBe($before);
})->with([
    'nothing' => [[]],
    'only the panel entry' => [['panel.access']],
]);

test('built-in roles cannot be changed or deleted', function (UserRole $builtIn) {
    $admin = User::factory()->admin()->create();
    $role = Role::findByName($builtIn->value);
    $before = roleMatrix();

    asConfirmed($admin)
        ->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'Renamed', 'permissions' => ['tags.view_any']]))
        ->assertForbidden();
    asConfirmed($admin)->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(roleMatrix())->toBe($before)->and(AuditLog::query()->count())->toBe(0);
})->with(UserRole::cases());

test('built-in roles can be looked at', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.roles.edit', Role::findByName('editor')))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/edit', ROLE_PAGES_EXIST)
            ->where('role.name', 'editor')
            ->where('role.builtIn', true)
            ->where('can.update', false)
            ->where('can.delete', false));
});

test('nobody edits the role they hold', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    $role = Role::findByName('Client');
    $before = roleMatrix();

    $this->actingAs($client)->get(route('admin.roles.edit', $role))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/edit', ROLE_PAGES_EXIST)
            ->where('can.update', false)
            ->where('can.delete', false));
    asConfirmed($client)
        ->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'Mine']))
        ->assertForbidden();
    asConfirmed($client)->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(roleMatrix())->toBe($before);
});

test('a role that cannot be changed says why', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    panelRole('Stronger', ['tags.view_any', 'users.view_any']);
    panelRole('Readers', ['tags.view_any']);

    foreach ([
        'viewer' => 'built_in',
        'Client' => 'own',
        'Stronger' => 'broader',
        'Readers' => null,
    ] as $name => $reason) {
        $this->actingAs($client)->get(route('admin.roles.edit', Role::findByName($name)))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('readOnlyReason', $reason)
                ->where('can.update', $reason === null));
    }
});

/** The account of whoever built the site: a panel-made role and the reserved permission given directly. */
function integrator(string $roleName = 'Integrator'): User
{
    $integrator = accountWith(['site_settings.view', 'site_settings.update', 'tags.view_any'], $roleName);
    $integrator->givePermissionTo(Permission::ThemesAdvanced->value);

    return $integrator;
}

test('an administrator cannot weaken a stronger account through its role', function () {
    $admin = User::factory()->admin()->create();
    $integrator = integrator();
    $role = Role::findByName('Integrator');
    $version = RoleFormData::versionOf($role);
    $before = roleMatrix();

    $this->actingAs($admin)->get(route('admin.roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page
            ->where('readOnlyReason', 'stronger_account')
            ->where('can.update', false)
            ->where('can.delete', false));
    $this->actingAs($admin)->get(route('admin.roles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('items', fn (Collection $items): bool => $items->firstWhere('name', 'Integrator')['can']['update'] === false));

    asConfirmed($admin)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['tags.view_any']]))
        ->assertForbidden();
    asConfirmed($admin)->delete(route('admin.roles.destroy', $role))->assertForbidden();
    // The action decides for itself, on the locked role.
    expect(fn () => app(SaveRole::class)->handle($admin->fresh(), $role, 'Integrator', ['tags.view_any'], $version))
        ->toThrow(AuthorizationException::class);

    expect(roleMatrix())->toBe($before)
        ->and(AuditLog::query()->count())->toBe(0)
        ->and($integrator->fresh()->can('advanced', CustomTheme::class))->toBeTrue();
});

test('whoever holds the same direct permission may change such a role', function () {
    integrator();
    $holder = User::factory()->admin()->create();
    $holder->givePermissionTo(Permission::ThemesAdvanced->value);
    $role = Role::findByName('Integrator');

    asConfirmed($holder)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['site_settings.update']]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.roles.edit', $role));

    expect(permissionsOfRole('Integrator'))->toContain('site_settings.update')->not->toContain('tags.view_any');
});

test('a direct permission matters only for the roles of that account and only when the actor lacks it', function () {
    $admin = User::factory()->admin()->create();
    integrator();
    accountWith(['tags.view_any'], 'Readers');
    accountWith(['tags.view_any'], 'Writers')->givePermissionTo('tags.update');

    foreach (['Readers', 'Writers'] as $name) {
        $role = Role::findByName($name);

        asConfirmed($admin)
            ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['pages.view_any']]))
            ->assertSessionHasNoErrors();
        expect(permissionsOfRole($name))->toBe(['pages.view', 'pages.view_any', 'panel.access']);
    }
});

test('the edit screen shows how many accounts use the role', function () {
    $admin = User::factory()->admin()->create();
    $holder = accountWith(['tags.view_any'], 'Readers');

    $this->actingAs($admin)->get(route('admin.roles.edit', $holder->roles->first()))
        ->assertInertia(fn (Assert $page) => $page->where('role.usersCount', 1));
});

test('the edit screen shares the history only with those who may read the audit log', function () {
    $admin = User::factory()->admin()->create();
    $client = accountWith(['roles.manage', 'tags.view_any']);
    asConfirmed($admin)->post(route('admin.roles.store'), ['name' => 'Readers', 'permissions' => ['tags.view_any']]);
    $role = Role::findByName('Readers');

    $this->actingAs($client)->get(route('admin.roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page->missing('recordHistory'));
    $this->actingAs($admin)->get(route('admin.roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page
            ->has('recordHistory.entries', 1)
            // MySQL orders the keys of a JSON object itself.
            ->where('recordHistory.entries.0.changes', fn (Collection $changes): bool => $changes->where('field', 'permissions.tags')->values()->all() === [[
                'field' => 'permissions.tags', 'old' => null, 'new' => 'view, view_any', 'redacted' => false,
            ]]));
});

test('every permission has a label in the role editor', function (string $locale) {
    config(['permissions.resources' => ['price_lists' => ['owned' => true, 'export' => true]]]);

    $abilities = array_unique(array_map(
        fn (string $name): string => Str::after($name, '.'),
        array_diff(app(PermissionCatalog::class)->names(), [Permission::PanelAccess->value]),
    ));
    $missing = array_filter($abilities, fn (string $ability): bool => ! Lang::hasForLocale("admin.roles.abilities.{$ability}", $locale));

    expect($abilities)->toContain('view_any', 'export', 'manage')->and($missing)->toBe([]);
})->with(['en', 'pl', 'de']);

test('a role with more permissions than the actor cannot be changed or deleted', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    $role = panelRole('Stronger', ['tags.view_any', 'users.update', 'users.view_any']);
    $before = roleMatrix();

    asConfirmed($client)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['tags.view_any']]))
        ->assertForbidden();
    asConfirmed($client)->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(roleMatrix())->toBe($before);
});

test('a client manages the roles within their own permissions', function () {
    $client = accountWith(['roles.manage', 'tags.view_any', 'tags.view', 'tags.update']);

    asConfirmed($client)
        ->post(route('admin.roles.store'), ['name' => 'Helper', 'permissions' => ['tags.update']])
        ->assertSessionHasNoErrors();
    $role = Role::findByName('Helper');

    asConfirmed($client)
        ->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'Aide', 'permissions' => ['tags.view']]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.roles.edit', $role));
    expect(permissionsOfRole('Aide'))->toBe(['panel.access', 'tags.view', 'tags.view_any']);

    asConfirmed($client)->delete(route('admin.roles.destroy', $role))
        ->assertRedirect(route('admin.roles.index'));
    expect(Role::query()->whereKey($role->id)->exists())->toBeFalse();
});

test('a directly granted permission counts for the grant check', function () {
    $client = accountWith(['roles.manage']);
    $client->givePermissionTo('tags.view_any');

    expect(app(GrantGuard::class)->covers($client->fresh(), ['roles.manage', 'tags.view_any']))->toBeTrue()
        ->and(app(GrantGuard::class)->covers($client->fresh(), ['tags.view_any', 'tags.view']))->toBeFalse();
});

test('the grant check knows no special role names', function () {
    $admin = User::factory()->admin()->create();
    Role::findByName('admin')->revokePermissionTo('tags.delete');

    expect(app(GrantGuard::class)->covers($admin->fresh(), ['tags.delete']))->toBeFalse();
});

test('a role in use cannot be deleted', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Busy', ['tags.view_any']);
    User::factory()->count(2)->create()->each(fn (User $user) => $user->assignRole($role));

    asConfirmed($admin)->delete(route('admin.roles.destroy', $role))
        ->assertSessionHasErrors(['role' => __('admin.roles.inUse', ['count' => 2])]);

    expect(Role::query()->whereKey($role->id)->exists())->toBeTrue()
        ->and(DB::table('model_has_roles')->where('role_id', $role->id)->count())->toBe(2)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('reserved and duplicate names are rejected', function (string $name) {
    $admin = User::factory()->admin()->create();
    panelRole('Sklep', ['tags.view_any']);
    panelRole('Łódź', ['tags.view_any']);
    $other = panelRole('Other', ['tags.view_any']);
    $before = roleMatrix();

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => $name, 'permissions' => ['tags.view_any']])
        ->assertSessionHasErrors('name');
    asConfirmed($admin)
        ->put(route('admin.roles.update', $other), roleForm($other, ['name' => $name]))
        ->assertSessionHasErrors('name');

    expect(roleMatrix())->toBe($before);
})->with([
    'Admin', 'EDITOR', 'viewer', 'none', 'all', 'ALL', 'Administrator', 'redaktor', 'Betrachter (nur lesen)',
    'Podgląd (tylko odczyt)', 'PODGLĄD (TYLKO ODCZYT)', 'Brak  dostępu do panelu', 'no panel access',
    'sklep', ' SKLEP ', 'ŁÓDŹ', 'a', str_repeat('a', 51), "Ad\u{200B}min",
]);

test('a name with the list separator of role checks is rejected', function () {
    $admin = User::factory()->admin()->create();
    $before = roleMatrix();

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => 'Shop|admin', 'permissions' => ['tags.view_any']])
        ->assertSessionHasErrors(['name' => __('admin.roles.nameSeparator')]);

    expect(roleMatrix())->toBe($before);
});

test('a role keeps its own name in another letter case', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Sklep', ['tags.view_any']);

    asConfirmed($admin)
        ->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'SKLEP']))
        ->assertSessionHasNoErrors();

    expect($role->fresh()->name)->toBe('SKLEP');
});

test('a concurrent creation of the same name ends in a validation error', function () {
    $admin = User::factory()->admin()->create();
    // The other request wins between the duplicate check and the insert.
    Role::creating(function (Role $role): void {
        DB::table('roles')->insert(['name' => $role->name, 'guard_name' => 'web']);
    });

    asConfirmed($admin)
        ->post(route('admin.roles.store'), ['name' => 'Twin', 'permissions' => ['tags.view_any']])
        ->assertSessionHasErrors('name');

    expect(AuditLog::query()->count())->toBe(0);
});

test('a stale form is rejected', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $stale = roleForm($role, ['name' => 'Late']);
    // Permissions alone change, within the same second.
    $role->givePermissionTo('tags.view');

    asConfirmed($admin)->put(route('admin.roles.update', $role), $stale)
        ->assertSessionHasErrors('conflict');

    expect(permissionsOfRole('Readers'))->toBe(['panel.access', 'tags.view', 'tags.view_any']);
});

test('role changes are audited', function () {
    $admin = User::factory()->admin()->create();

    asConfirmed($admin)->post(route('admin.roles.store'), ['name' => 'Readers', 'permissions' => ['tags.view_any']]);
    $role = Role::findByName('Readers');
    asConfirmed($admin)->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['panel.access', 'faqs.view_any']]));
    // An unchanged role leaves no entry.
    asConfirmed($admin)->put(route('admin.roles.update', $role), roleForm($role));
    asConfirmed($admin)->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'Writers']));
    asConfirmed($admin)->delete(route('admin.roles.destroy', $role));

    $entries = AuditLog::query()->orderBy('id')->get();

    expect($entries->pluck('action')->all())->toBe([AuditAction::RoleCreated, AuditAction::RoleUpdated, AuditAction::RoleUpdated, AuditAction::RoleDeleted])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$admin->id])
        // MySQL reorders the keys of a JSON column.
        ->and($entries[0]->changes)->toEqual([
            'name' => ['old' => null, 'new' => 'Readers'],
            'permissions.panel' => ['old' => null, 'new' => 'access'],
            'permissions.tags' => ['old' => null, 'new' => 'view, view_any'],
        ])
        // The name is recorded only when it changes.
        ->and($entries[1]->changes)->toEqual([
            'permissions.faqs' => ['old' => null, 'new' => 'view, view_any'],
            'permissions.tags' => ['old' => 'view, view_any', 'new' => null],
        ])
        ->and($entries[2]->changes)->toEqual(['name' => ['old' => 'Readers', 'new' => 'Writers']])
        ->and($entries[3]->changes)->toEqual([
            'name' => ['old' => 'Writers', 'new' => null],
            'permissions.faqs' => ['old' => 'view, view_any', 'new' => null],
            'permissions.panel' => ['old' => 'access', 'new' => null],
        ]);
});

/**
 * The cached matrix as it is now; the returned closure puts it back, as a
 * request reading the database before the commit of a change would.
 *
 * @return Closure(): void
 */
function stalePermissionCache(): Closure
{
    $registrar = app(PermissionRegistrar::class);
    $registrar->getPermissions();
    $key = config('permission.cache.key');
    $stale = cache()->get($key);

    expect($stale)->not->toBeNull();

    return function () use ($registrar, $key, $stale): void {
        cache()->put($key, $stale);
        $registrar->clearPermissionsCollection();
    };
}

test('a changed role applies to its holders on their next request', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $holder = User::factory()->create()->assignRole($role);

    $this->actingAs($holder->fresh())->get(route('admin.tags.index'))->assertOk();

    AuditLog::creating(stalePermissionCache());
    asConfirmed($admin)->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['faqs.view_any']]))
        ->assertSessionHasNoErrors();

    $this->actingAs($holder->fresh())->get(route('admin.tags.index'))->assertForbidden();
});

test('a deleted role leaves the permission cache', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $cachedRoles = fn (): array => app(PermissionRegistrar::class)->getPermissions()
        ->flatMap->roles->pluck('name')->unique()->values()->all();

    expect($cachedRoles())->toContain('Readers');
    // After the listener of the package, which forgets before the commit.
    Role::deleted(stalePermissionCache());

    asConfirmed($admin)->delete(route('admin.roles.destroy', $role))->assertSessionHasNoErrors();

    expect($cachedRoles())->not->toContain('Readers');
});

test('the actions enforce the rules without the request and the policy middleware', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    $editor = User::factory()->editor()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $before = roleMatrix();

    expect(fn () => app(SaveRole::class)->handle($editor, null, 'Sneaky', ['tags.view_any']))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveRole::class)->handle($client, null, 'Sneaky', ['users.update']))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(SaveRole::class)->handle($client, Role::findByName('Client'), 'Mine', ['tags.view_any']))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(SaveRole::class)->handle($client, Role::findByName('viewer'), 'Mine', ['tags.view_any']))
        ->toThrow(AuthorizationException::class)
        // An update without the version of the form never overwrites.
        ->and(fn () => app(SaveRole::class)->handle($client, $role, 'Blind', ['tags.view_any']))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(DeleteRole::class)->handle($editor, $role))
        ->toThrow(AuthorizationException::class)
        ->and(roleMatrix())->toBe($before);
});

/**
 * An actor whose loaded relations still grant the tag permissions that the
 * database has just taken away.
 */
function actorWithStaleGrant(string $relation): User
{
    $tags = ['tags.view', 'tags.view_any'];
    $client = accountWith($relation === 'roles' ? ['roles.manage', ...$tags] : ['roles.manage']);

    if ($relation === 'permissions') {
        $client->givePermissionTo($tags);
    }

    $client->load('roles.permissions', 'permissions');
    $current = User::query()->findOrFail($client->id);

    $relation === 'roles'
        ? $current->syncRoles([panelRole('Weaker', ['roles.manage'])])
        : $current->revokePermissionTo($tags);

    return $client;
}

test('saving a role reads the grants of the actor anew', function (string $relation) {
    $client = actorWithStaleGrant($relation);
    $before = roleMatrix();

    expect(fn () => app(SaveRole::class)->handle($client, null, 'Late', ['tags.view_any']))
        ->toThrow(ValidationException::class)
        ->and(roleMatrix())->toBe($before);
})->with(['roles', 'permissions']);

test('deleting a role reads the grants of the actor anew', function (string $relation) {
    $role = panelRole('Readers', ['tags.view_any']);
    $client = actorWithStaleGrant($relation);

    expect(fn () => app(DeleteRole::class)->handle($client, $role))
        ->toThrow(AuthorizationException::class)
        ->and(Role::query()->whereKey($role->id)->exists())->toBeTrue();
})->with(['roles', 'permissions']);

test('a change of the roles locks the account of the actor before the roles', function (string $change) {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $tables = [];
    DB::listen(function (QueryExecuted $query) use (&$tables): void {
        preg_match('/^select .+? from [`"](\w+)[`"]/i', $query->sql, $from);
        $tables[] = $from[1] ?? $query->sql;
    });

    $change === 'save'
        ? app(SaveRole::class)->handle($admin, null, 'Ordered', ['tags.view_any'])
        : app(DeleteRole::class)->handle($admin, $role);

    expect(array_slice($tables, 0, 2))->toBe(['users', 'roles']);
})->with(['save', 'delete']);

test('a permission that left the closed set does not lock a role', function () {
    config(['permissions.resources' => []]);
    $admin = User::factory()->admin()->create();
    $role = panelRole('Old', ['tags.view_any']);
    $role->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('widgets.view_any'));

    $this->actingAs($admin)->get(route('admin.roles.edit', $role))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/edit', ROLE_PAGES_EXIST)
            ->where('role.permissions', ['panel.access', 'tags.view_any'])
            ->where('can.update', true));
});

test('a leftover permission is kept from an actor who does not hold it', function () {
    $client = accountWith(['roles.manage', 'tags.view', 'tags.view_any']);
    $role = panelRole('Old', ['tags.view_any']);
    $role->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('widgets.view_any'));
    $before = roleMatrix();

    asConfirmed($client)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['tags.view_any']]))
        ->assertForbidden();
    asConfirmed($client)->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(roleMatrix())->toBe($before);
});

test('an actor holding the whole closed set repairs a role with a leftover permission', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Old', ['tags.view_any']);
    $role->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate('widgets.view_any'));

    asConfirmed($admin)
        ->put(route('admin.roles.update', $role), roleForm($role, ['permissions' => ['tags.view_any']]))
        ->assertSessionHasNoErrors();

    expect(permissionsOfRole('Old'))->toBe(['panel.access', 'tags.view', 'tags.view_any']);
});

test('a permission is offered only with the view permissions it brings', function () {
    $client = accountWith(['roles.manage', 'tags.update', 'faqs.view', 'faqs.view_any', 'faqs.update']);

    $this->actingAs($client)->get(route('admin.roles.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/create', ROLE_PAGES_EXIST)
            ->where('grantable', ['faqs.update', 'faqs.view', 'faqs.view_any', 'panel.access', 'roles.manage']));
});

test('the permission cache lives at most a minute', function () {
    $now = now();
    $expiry = $now->add(app(PermissionRegistrar::class)->cacheExpirationTime);

    expect($expiry->getTimestamp() - $now->getTimestamp())->toBeGreaterThan(0)->toBeLessThanOrEqual(60);
});

test('the audit view shows every permission of a broad role', function () {
    $admin = User::factory()->admin()->create();
    $all = app(PermissionCatalog::class)->names();
    sort($all);

    app(SaveRole::class)->handle($admin, null, 'Everything', $all);
    app(DeleteRole::class)->handle($admin, Role::findByName('Everything'));

    $this->actingAs($admin)->get(route('admin.audit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('items', function (Collection $items) use ($all): bool {
            expect($items)->toHaveCount(2);

            foreach ($items as $item) {
                $side = $item['action'] === AuditAction::RoleCreated->value ? 'new' : 'old';
                $shown = [];

                foreach ($item['changes'] as $change) {
                    if (str_starts_with($change['field'], 'permissions.')) {
                        expect($change['redacted'])->toBeFalse();

                        foreach (explode(', ', $change[$side]) as $ability) {
                            $shown[] = Str::after($change['field'], 'permissions.').'.'.$ability;
                        }
                    }
                }

                sort($shown);
                expect($shown)->toBe($all)->toContain('users.update', 'roles.manage');
            }

            return true;
        }));
});

test('every permission section of the audit has a label', function (string $locale) {
    app()->setLocale($locale);

    foreach (app(PermissionCatalog::class)->names() as $name) {
        $key = 'admin.revisions.diff.fields.permissions.'.Str::before($name, '.');

        expect(__($key))->not->toBe($key);
    }
})->with(['pl', 'en', 'de']);

test('only a clash of role names is reported as a taken name', function () {
    $admin = User::factory()->admin()->create();
    // A unique violation that has nothing to do with the name.
    AuditLog::creating(function (): void {
        DB::table('roles')->insert(['name' => 'admin', 'guard_name' => 'web']);
    });

    expect(fn () => app(SaveRole::class)->handle($admin, null, 'Readers', ['tags.view_any']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the list shows the usage and what the actor may do with each role', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    panelRole('Readers', ['tags.view_any']);

    $this->actingAs($client)->get(route('admin.roles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/index', ROLE_PAGES_EXIST)
            ->where('can.create', true)
            ->where('items.0.name', 'admin')
            ->where('items.0.label', 'Administrator')
            ->where('items.0.builtIn', true)
            ->where('items.0.can', ['update' => false, 'delete' => false, 'copy' => false])
            ->where('items.3.name', 'Client')
            ->where('items.3.usersCount', 1)
            ->where('items.3.can', ['update' => false, 'delete' => false, 'copy' => true])
            ->where('items.4.name', 'Readers')
            ->where('items.4.label', 'Readers')
            ->where('items.4.usersCount', 0)
            ->where('items.4.can', ['update' => true, 'delete' => true, 'copy' => true]));
});

test('a role can be copied exactly when it is offered as a template', function () {
    $client = accountWith(['roles.manage', 'tags.view_any']);
    panelRole('Readers', ['tags.view_any']);
    panelRole('Stronger', ['tags.view_any', 'users.view_any']);

    foreach (['admin' => false, 'Client' => true, 'Readers' => true, 'Stronger' => false] as $name => $copy) {
        $role = Role::findByName($name);

        $this->actingAs($client)->get(route('admin.roles.edit', $role))
            ->assertInertia(fn (Assert $page) => $page
                ->where('can.copy', $copy)
                ->where('templates', fn (Collection $templates): bool => $templates->contains('value', (string) $role->id) === $copy));
    }
});

test('the list needs no query per role', function () {
    $admin = User::factory()->admin()->create();
    $queries = function () use ($admin): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs(User::query()->findOrFail($admin->id))->get(route('admin.roles.index'))->assertOk();

        return count(DB::getQueryLog());
    };
    integrator();
    $queries();
    $before = $queries();

    foreach (range(1, 5) as $number) {
        integrator("Integrator {$number}");
    }
    $queries();

    expect($queries())->toBe($before);
});

test('the create screen offers only what the actor can grant', function () {
    $client = accountWith(['roles.manage', 'tags.view', 'tags.view_any']);
    panelRole('Readers', ['tags.view_any']);

    $this->actingAs($client)->get(route('admin.roles.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/roles/create', ROLE_PAGES_EXIST)
            ->where('role', null)
            ->where('can', ['update' => true, 'delete' => false, 'copy' => false])
            ->where('grantable', ['panel.access', 'roles.manage', 'tags.view', 'tags.view_any'])
            ->has('sections')
            ->has('templates', 2)
            ->where('templates.0.label', 'Client')
            ->where('templates.1.label', 'Readers')
            ->where('templates.1.permissions', ['panel.access', 'tags.view_any']));
});

test('the roles entry takes the place of a hidden users entry', function () {
    $manager = accountWith(['roles.manage']);

    expect(visibleMenuIds($manager))->toContain('roles')->not->toContain('users')
        ->and(visibleMenuIds(User::factory()->admin()->create()))->toContain('users', 'roles');
    $this->actingAs($manager)->get(route('admin.roles.index'))->assertOk();
});

test('editors and viewers get 403', function (UserRole $userRole) {
    $actor = User::factory()->withRole($userRole)->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $before = roleMatrix();

    asConfirmed($actor)->get(route('admin.roles.index'))->assertForbidden();
    asConfirmed($actor)->get(route('admin.roles.create'))->assertForbidden();
    asConfirmed($actor)->post(route('admin.roles.store'), ['name' => 'New', 'permissions' => ['tags.view_any']])->assertForbidden();
    asConfirmed($actor)->get(route('admin.roles.edit', $role))->assertForbidden();
    asConfirmed($actor)->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'New']))->assertForbidden();
    asConfirmed($actor)->delete(route('admin.roles.destroy', $role))->assertForbidden();

    expect(roleMatrix())->toBe($before)->and(AuditLog::query()->count())->toBe(0);
})->with([UserRole::Editor, UserRole::Viewer]);

test('role changes require a recently confirmed password', function () {
    $admin = User::factory()->admin()->create();
    $role = panelRole('Readers', ['tags.view_any']);
    $before = roleMatrix();
    $this->actingAs($admin)->withHeaders(['X-Inertia' => 'true']);

    $this->post(route('admin.roles.store'), ['name' => 'New', 'permissions' => ['tags.view_any']])->assertStatus(423);
    $this->put(route('admin.roles.update', $role), roleForm($role, ['name' => 'New']))->assertStatus(423);
    $this->delete(route('admin.roles.destroy', $role))->assertStatus(423);

    expect(roleMatrix())->toBe($before);
});
