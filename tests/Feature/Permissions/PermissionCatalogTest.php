<?php

use App\Data\Admin\Roles\PermissionSectionData;
use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Support\Permissions\GeneratedPermissions;
use App\Support\Permissions\PermissionCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

function permissionSection(string $id): PermissionSectionData
{
    return collect((new PermissionCatalog)->sections())->firstOrFail(fn (PermissionSectionData $section): bool => $section->id === $id);
}

test('every permission a role may hold belongs to exactly one section', function () {
    config(['permissions.resources' => ['widgets' => ['owned' => true, 'export' => true]]]);

    $grouped = collect((new PermissionCatalog)->sections())->flatMap(fn (PermissionSectionData $section): array => $section->full);

    expect([...$grouped->all(), Permission::PanelAccess->value])->toEqualCanonicalizing([
        ...array_diff(array_column(Permission::cases(), 'value'), array_column(Permission::reserved(), 'value')),
        ...GeneratedPermissions::names(),
    ]);
});

test('a reserved permission is no part of the catalog', function () {
    $catalog = new PermissionCatalog;
    $reserved = Permission::ThemesAdvanced->value;

    expect(array_column($catalog->sections(), 'id'))->not->toContain('themes')
        ->and($catalog->names())->not->toContain($reserved)
        ->and($catalog->normalize([$reserved]))->toBe([])
        ->and($catalog->normalize([$reserved, 'tags.view_any']))->toBe(['panel.access', 'tags.view', 'tags.view_any']);
});

test('every level contains the previous one', function () {
    foreach ((new PermissionCatalog)->sections() as $section) {
        expect(array_diff($section->view, $section->edit))->toBe([])
            ->and(array_diff($section->edit, $section->full))->toBe([]);
    }
});

test('a section is graded from view to full', function () {
    $pages = permissionSection('pages');

    expect($pages->view)->toEqualCanonicalizing(['pages.view_any', 'pages.view', 'pages.preview'])
        ->and($pages->edit)->toContain('pages.publish')->not->toContain('pages.delete')
        ->and($pages->full)->toContain('pages.force_delete');
});

test('the queue monitor is a full ability of the system section', function () {
    $system = permissionSection('system');

    expect($system->view)->toBe([])
        ->and($system->edit)->toBe([])
        ->and($system->full)->toBe(['horizon.view']);
});

test('editing never brings an ability nobody decided about', function () {
    config(['permissions.resources' => ['widgets' => ['owned' => true, 'export' => true]]]);

    $abilities = collect((new PermissionCatalog)->sections())
        ->flatMap(fn (PermissionSectionData $section): array => array_diff($section->edit, $section->view))
        ->map(fn (string $name): string => Str::after($name, '.'))
        ->unique()
        ->values()
        ->all();

    // A new ability lands in "edit" by default: add it here or to FULL_ABILITIES.
    expect($abilities)->toEqualCanonicalizing(['create', 'update', 'publish', 'reorder', 'retry', 'moderate']);
});

test('the sections follow the enum, then generated resources and the queue monitor', function () {
    config(['permissions.resources' => ['widgets' => ['owned' => false, 'export' => false]]]);

    $ids = array_column((new PermissionCatalog)->sections(), 'id');

    expect(array_slice($ids, 0, 3))->toBe(['pages', 'articles', 'faqs'])
        ->and(array_slice($ids, -4))->toBe(['users', 'roles', 'widgets', 'system']);
});

test('every section of the starter has a label in every panel language', function (string $locale) {
    app()->setLocale($locale);

    foreach ((new PermissionCatalog)->sections() as $section) {
        expect($section->label)->not->toStartWith('admin.')->not->toBe($section->id);
    }
})->with(['en', 'pl', 'de']);

test('editing a section includes seeing it', function () {
    expect((new PermissionCatalog)->normalize(['tags.update']))
        ->toBe(['panel.access', 'tags.update', 'tags.view', 'tags.view_any']);
});

test('normalizing adds only abilities that exist', function (array $selected, array $expected) {
    expect((new PermissionCatalog)->normalize($selected))->toBe($expected);
})->with([
    'a section without view' => [['projects.update', 'projects.update'], ['panel.access', 'projects.update', 'projects.view_any']],
    'a section without view abilities' => [['roles.manage'], ['panel.access', 'roles.manage']],
    'the panel alone' => [['panel.access'], ['panel.access']],
    'nothing' => [[], []],
    'unknown names' => [['projects.view', 'nope'], []],
]);

test('the seeder leaves custom roles alone', function () {
    $role = Role::findOrCreate('Sklep');
    $role->syncPermissions(['tags.view_any']);

    $this->seed(RolePermissionSeeder::class);
    $this->seed(RolePermissionSeeder::class);

    expect($role->fresh()->permissions()->pluck('name')->all())->toBe(['tags.view_any']);
});

test('the migration grants role management to the administrator only', function () {
    Role::findByName(UserRole::Admin->value)->revokePermissionTo(Permission::RolesManage->value);

    $migration = require collect(glob(database_path('migrations/*_sync_role_management_permission.php')))->sole();
    $migration->up();

    $holders = Role::query()->whereHas('permissions', fn ($query) => $query->where('name', Permission::RolesManage->value))->pluck('name')->all();

    expect($holders)->toBe([UserRole::Admin->value]);
});

test('generated resources get their own section', function () {
    config(['permissions.resources' => ['case-widgets' => ['owned' => false, 'export' => true]]]);

    $section = permissionSection('case-widgets');

    expect($section->label)->toBe('Case Widgets')
        ->and($section->view)->toBe(['case-widgets.view_any', 'case-widgets.view'])
        ->and($section->edit)->toBe([...$section->view, 'case-widgets.create', 'case-widgets.update'])
        ->and($section->full)->toBe([...$section->edit, 'case-widgets.delete', 'case-widgets.export']);
});

test('a generated section takes the label of its menu entry', function () {
    config(['permissions.resources' => ['case-widgets' => ['owned' => false, 'export' => false]]]);
    app('translator')->addLines(['admin.caseWidgets.navLabel' => 'Widgets of cases'], app()->getLocale());

    expect(permissionSection('case-widgets')->label)->toBe('Widgets of cases');
});
