<?php

use App\Data\Admin\Menu\AdminMenuGroupData;
use App\Data\Admin\Menu\AdminMenuItemData;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\AdminMenu\AdminMenu;
use App\Support\AdminMenu\BuildAdminMenu;
use App\Support\AdminMenu\MenuNode;
use App\Support\AdminMenu\RouteAccess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    config([
        'modules.faq' => true,
        'modules.comments' => true,
        'modules.newsletter' => true,
        'modules.lead_magnets' => true,
    ]);
    Http::fake();
});

/**
 * Every entry the user can click, children included, without the anchors that
 * only the command palette lists.
 *
 * @return list<AdminMenuItemData>
 */
function menuEntries(User $user): array
{
    $menu = app(BuildAdminMenu::class)->handle($user);
    $items = [...array_merge(...array_map(fn (AdminMenuGroupData $group): array => $group->items, $menu['groups'])), ...$menu['footer']];

    return flattenMenuItems($items);
}

/**
 * @param  list<AdminMenuItemData>  $items
 * @return list<AdminMenuItemData>
 */
function flattenMenuItems(array $items): array
{
    $flat = [];

    foreach ($items as $item) {
        if ($item->searchOnly) {
            continue;
        }

        $flat = [...$flat, $item, ...flattenMenuItems($item->children)];
    }

    return $flat;
}

/**
 * @return list<MenuNode>
 */
function menuNodes(): array
{
    $flatten = function (array $nodes) use (&$flatten): array {
        $flat = [];

        foreach ($nodes as $node) {
            $flat = [...$flat, $node, ...$flatten($node->children)];
        }

        return $flat;
    };

    return $flatten([...array_merge(...array_column(AdminMenu::groups(), 'nodes')), ...AdminMenu::footer()]);
}

test('every visible entry opens for the role', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    $entries = menuEntries($user);

    expect($entries)->not->toBeEmpty();

    foreach ($entries as $entry) {
        expect($this->actingAs($user)->get($entry->href)->status())->toBe(200, $entry->id);
    }
})->with(UserRole::cases());

test('every hidden entry is forbidden for the role', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    $visible = array_column(menuEntries($user), 'id');
    // The design system is registered in the local environment only.
    $hidden = array_filter(menuNodes(), fn (MenuNode $node): bool => ! in_array($node->id, $visible, true) && $node->route !== 'admin.design-system');

    expect($hidden)->not->toBeEmpty();

    foreach ($hidden as $node) {
        expect($this->actingAs($user)->get(route($node->route))->status())->toBe(403, $node->id);
    }
})->with([UserRole::Editor, UserRole::Viewer]);

test('every menu route declares its permission', function () {
    foreach (menuNodes() as $node) {
        if (in_array($node->route, ['admin.index', 'admin.design-system'], true)) {
            continue;
        }

        $route = Route::getRoutes()->getByName($node->route);

        expect($route)->not->toBeNull($node->id)
            ->and(array_filter($route->gatherMiddleware(), fn (string $middleware): bool => str_starts_with($middleware, 'can:')))
            ->not->toBeEmpty($node->id);
    }
});

test('a disabled module hides its entries', function () {
    config(['modules.faq' => false]);

    expect(array_column(menuEntries(User::factory()->admin()->create()), 'id'))
        ->toContain('pages')
        ->not->toContain('faqs');
});

test('a group without visible entries is left out', function () {
    $menu = app(BuildAdminMenu::class)->handle(User::factory()->viewer()->create());

    expect(array_column($menu['groups'], 'id'))
        ->toContain('website')
        ->not->toContain('system')
        ->not->toContain('communication');
});

test('a child stays reachable when its parent is hidden', function () {
    $this->mock(RouteAccess::class)
        ->shouldReceive('allows')
        ->andReturnUsing(fn (User $user, string $routeName): bool => $routeName === 'admin.redirects.not-found.index');

    $menu = app(BuildAdminMenu::class)->handle(User::factory()->admin()->create());

    expect($menu['groups'])->toHaveCount(1)
        ->and($menu['groups'][0]->id)->toBe('seo')
        ->and(array_column($menu['groups'][0]->items, 'id'))->toBe(['not-found'])
        ->and($menu['footer'])->toBe([]);
});

test('the sections of the site settings are listed for the palette only', function () {
    $settings = collect(menuEntries(User::factory()->admin()->create()))->firstWhere('id', 'site-settings');

    expect($settings->children)->toHaveCount(10)
        ->and($settings->children[0]->searchOnly)->toBeTrue()
        ->and($settings->children[0]->href)->toBe('/admin/site-settings#section-theme');
});

test('access is read from cached routes', function () {
    $user = User::factory()->editor()->create();
    $expected = array_column(menuEntries($user), 'id');

    Route::setCompiledRoutes(Route::getRoutes()->compile());

    expect(array_column(menuEntries($user), 'id'))->toBe($expected)
        ->not->toContain('users');
});

test('the menu is shared with panel pages only', function () {
    $user = User::factory()->admin()->create(['admin_locale' => 'pl']);

    // Inertia keeps shared props between requests of one test: public page first.
    $this->actingAs($user)->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('adminMenu'));

    $this->actingAs($user)->get(route('admin.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('adminMenu.groups')
            ->has('adminMenu.footer')
            ->where('adminMenu.groups.0.items.0.label', __('admin.dashboard', [], 'pl')));
});

test('every icon of the menu is mapped', function () {
    $source = file_get_contents(resource_path('js/lib/admin-menu-icons.ts'));
    preg_match('/const adminMenuIcons[^=]*= \{(.*?)\n\};/s', (string) $source, $map);
    preg_match_all("/^\s+'?([a-z0-9-]+)'?:/m", $map[1] ?? '', $mapped);

    $used = array_unique(array_map(fn (MenuNode $node): string => $node->icon, menuNodes()));

    expect(array_values(array_diff($used, $mapped[1])))->toBe([]);
});

test('keywords are split from one comma-separated translation', function () {
    __('admin.dashboard');
    app('translator')->addLines(['admin.users.keywords' => ' accounts, user roles ,,logins '], 'en');

    $users = collect(menuEntries(User::factory()->admin()->create()))->firstWhere('id', 'users');

    expect($users->keywords)->toBe(['accounts', 'user roles', 'logins']);
});

test('a menu route authorised against a record is refused', function () {
    Route::get('/menu-probe/{user}', fn () => null)->middleware('can:update,user')->name('menu.probe');
    Route::getRoutes()->refreshNameLookups();

    app(RouteAccess::class)->allows(User::factory()->admin()->create(), 'menu.probe');
})->throws(LogicException::class, 'menu.probe');

test('the menu has at most three levels', function () {
    $top = [...array_merge(...array_column(AdminMenu::groups(), 'nodes')), ...AdminMenu::footer()];

    // Group, entry, sub-entry: a child never has children of its own.
    foreach ($top as $node) {
        foreach ($node->children as $child) {
            expect($child->children)->toBe([], $child->id);
        }
    }
});

test('entry ids are unique', function () {
    // Top-level ids are React and localStorage keys; a child takes such a
    // place when its parent is hidden, so children count too.
    $ids = array_map(fn (MenuNode $node): string => $node->id, menuNodes());

    expect(array_values(array_diff_assoc($ids, array_unique($ids))))->toBe([]);
});
