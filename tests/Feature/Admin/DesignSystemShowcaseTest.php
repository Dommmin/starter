<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Load the showcase route file the way web.php does (inside the `web`
 * group); the test run boots outside `local`, so it was skipped at boot.
 */
function loadDesignSystemShowcaseRoutes(): void
{
    Route::middleware('web')->group(base_path('routes/design-system.php'));

    app('router')->getRoutes()->refreshNameLookups();
}

function registerLocalDesignSystemShowcase(): void
{
    app()->detectEnvironment(fn (): string => 'local');

    loadDesignSystemShowcaseRoutes();
}

test('an admin opens the showcase in the local environment', function () {
    registerLocalDesignSystemShowcase();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->get('/admin/design-system')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/design-system/index')
            ->where('adminMenu', menuHasEntry('design-system'))
            ->where('i18n.messages.showcase.title', 'Design system')
            ->has('i18n.messages.showcase.forms')
            ->where('i18n.messages.admin.designSystem', ['navLabel' => 'Design system']),
        );
});

test('the showcase labels follow the admin locale of the account', function () {
    registerLocalDesignSystemShowcase();
    $admin = User::factory()->admin()->withTwoFactor()->create(['admin_locale' => 'pl']);

    $this->actingAs($admin)
        ->get('/admin/design-system')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('i18n.locale', 'pl')
            ->where('i18n.messages.showcase.tables.noResultsTitle', trans('showcase.tables.noResultsTitle', [], 'pl')),
        );
});

test('other panel pages do not receive the showcase catalog', function () {
    registerLocalDesignSystemShowcase();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->get(route('admin.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('adminMenu', menuHasEntry('design-system'))
            ->has('i18n.messages.admin.designSystem.navLabel')
            ->missing('i18n.messages.showcase')
            ->missing('i18n.messages.admin.designSystem.title'),
        );
});

test('the showcase does not exist outside the local environment', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    expect(app()->environment('local'))->toBeFalse();

    $this->actingAs($admin)->get('/admin/design-system')->assertNotFound();

    $this->actingAs($admin)
        ->get(route('admin.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('adminMenu', menuHasEntry('design-system', false)));
});

test('the showcase controller refuses to render outside local even when the route is loaded', function () {
    loadDesignSystemShowcaseRoutes();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->get('/admin/design-system')->assertNotFound();
});

test('guests are redirected to the login page', function () {
    registerLocalDesignSystemShowcase();

    $this->get('/admin/design-system')->assertRedirect(route('login'));
});

test('unverified accounts are sent to email verification', function () {
    registerLocalDesignSystemShowcase();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/admin/design-system')->assertRedirect(route('verification.notice'));
});

/*
| In `local`, User::hasPermission() grants every permission to every account,
| so the panel guard is exercised with the route loaded outside `local`.
*/
test('accounts without panel access are forbidden by the panel guard', function () {
    loadDesignSystemShowcaseRoutes();
    $user = User::factory()->create();

    $this->actingAs($user)->get('/admin/design-system')->assertForbidden();
});
