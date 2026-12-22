<?php

use App\Enums\Permission;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use App\Support\Audit\AuditSubjectLinks;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'modules.comments' => true, 'modules.newsletter' => true, 'modules.faq' => true]);
});

/**
 * An account outside the built-in roles that only reads one section.
 */
function viewOnlyAccount(Permission ...$permissions): User
{
    $user = User::factory()->create();
    $user->givePermissionTo(array_map(
        fn (Permission $permission): string => $permission->value,
        [Permission::PanelAccess, ...$permissions],
    ));

    return $user;
}

test('a view-only account is offered no action the section routes refuse', function (string $routeName, Permission $permission, array $abilities) {
    $this->actingAs(viewOnlyAccount($permission))->get(route($routeName))
        ->assertOk()
        ->assertInertia(function (Assert $inertia) use ($abilities) {
            foreach ($abilities as $ability) {
                $inertia->where($ability, false);
            }
        });

    $this->actingAs(User::factory()->admin()->create())->get(route($routeName))
        ->assertInertia(function (Assert $inertia) use ($abilities) {
            foreach ($abilities as $ability) {
                $inertia->where($ability, true);
            }
        });
})->with([
    'users' => ['admin.users.index', Permission::UsersViewAny, ['can.create']],
    'redirects' => ['admin.redirects.index', Permission::RedirectsViewAny, ['can.create', 'can.update', 'can.delete', 'can.import']],
    'contact forms' => ['admin.contact-forms.index', Permission::ContactFormsViewAny, ['canCreate', 'canUpdate']],
    'newsletter' => ['admin.newsletter.index', Permission::NewsletterViewAny, ['can.export', 'can.updateSettings', 'can.delete']],
    'services' => ['admin.services.index', Permission::ServicesViewAny, ['can.create', 'can.update', 'can.delete']],
    'projects' => ['admin.projects.index', Permission::ProjectsViewAny, ['can.create', 'can.update', 'can.delete']],
    'faqs' => ['admin.faqs.index', Permission::FaqsViewAny, ['can.create', 'can.update', 'can.delete', 'can.import']],
    'articles' => ['admin.articles.index', Permission::ArticlesViewAny, ['can.create', 'can.update', 'can.publish', 'can.delete']],
    'pages' => ['admin.pages.index', Permission::PagesViewAny, ['can.create', 'can.update', 'can.publish', 'can.delete']],
]);

test('a view-only account may neither edit nor delete a row of the user list', function () {
    $viewer = viewOnlyAccount(Permission::UsersViewAny);
    $administrator = User::factory()->admin()->create();
    // The newest account is listed first.
    $target = User::factory()->create(['created_at' => now()->addMinute()]);

    $this->actingAs($viewer)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('items.0.id', $target->id)
            ->where('items.0.role', null)
            ->where('items.0.can.update', false)
            ->where('items.0.can.delete', false));

    $this->actingAs($administrator)->get(route('admin.users.index'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('items.0.id', $target->id)
            ->where('items.0.can.update', true)
            ->where('items.0.can.delete', true));
});

test('creating does not imply updating on a list, and the create form stays editable', function (string $section, Permission $viewAny, Permission $create, Permission $update) {
    $creator = viewOnlyAccount($viewAny, $create);

    $this->actingAs($creator)->get(route("admin.{$section}.index"))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('can.create', true)->where('can.update', false));
    $this->actingAs($creator)->get(route("admin.{$section}.create"))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('can.update', true));

    $this->actingAs(viewOnlyAccount($viewAny, $update))->get(route("admin.{$section}.index"))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('can.create', false)->where('can.update', true));
})->with([
    'faqs' => ['faqs', Permission::FaqsViewAny, Permission::FaqsCreate, Permission::FaqsUpdate],
    'articles' => ['articles', Permission::ArticlesViewAny, Permission::ArticlesCreate, Permission::ArticlesUpdate],
    'pages' => ['pages', Permission::PagesViewAny, Permission::PagesCreate, Permission::PagesUpdate],
]);

test('the trash offers each row only what the account may do with it', function () {
    Page::factory()->create()->delete();
    Article::factory()->create()->delete();

    $this->actingAs(viewOnlyAccount(Permission::PagesViewTrashed))->get(route('admin.trash.index'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 2)
            ->where('items.0.canRestore', false)
            ->where('items.0.canPurge', false)
            ->where('items.1.canRestore', false)
            ->where('items.1.canPurge', false)
        );

    $this->actingAs(viewOnlyAccount(Permission::PagesViewTrashed, Permission::PagesRestore))->get(route('admin.trash.index'))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('items.0.type', 'pages')
            ->where('items.0.canRestore', true)
            ->where('items.0.canPurge', false)
            ->where('items.1.canRestore', false)
        );
});

test('the audit log links a record only for an account that may open it', function () {
    $service = Service::factory()->create();
    $page = Page::factory()->create();

    foreach ([$service, $page] as $record) {
        AuditLog::factory()->create(['subject_type' => $record->getMorphClass(), 'subject_id' => $record->id]);
    }

    $links = fn (User $user): array => collect($this->actingAs($user)->get(route('admin.audit.index'))->inertiaProps('items'))
        ->pluck('subjectUrl')->filter()->sort()->values()->all();

    expect($links(viewOnlyAccount(Permission::AuditLogsViewAny)))->toBe([])
        ->and($links(viewOnlyAccount(Permission::AuditLogsViewAny, Permission::PagesView)))->toBe([route('admin.pages.edit', $page)])
        ->and($links(User::factory()->admin()->create()))->toHaveCount(2);
});

test('the audit log asks for the ability the linked edit route requires', function () {
    foreach (AuditSubjectLinks::MAP as $entry) {
        $can = collect(Route::getRoutes()->getByName($entry['route'])->gatherMiddleware())
            ->filter(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'can:'))
            ->map(fn (string $middleware): string => explode(',', substr($middleware, 4))[0]);

        expect($can->values()->all())->toBe([$entry['ability']], $entry['route']);
    }
});
