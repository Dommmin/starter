<?php

use App\Actions\Content\BuildContentExport;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

test('an administrator downloads the content without accounts, messages or trashed pages', function () {
    $admin = User::factory()->admin()->create(['email' => 'secret-admin@example.com']);
    ContactMessage::factory()->create(['email' => 'secret-sender@example.com']);
    PageTranslation::factory()->for(Page::factory()->create(['created_by' => $admin->id]))->locale('en')->create(['title' => 'Kept page']);
    $trashed = Page::factory()->create();
    PageTranslation::factory()->for($trashed)->locale('en')->create(['title' => 'Trashed page']);
    $trashed->delete();
    Faq::factory()->create(['question' => 'A question?']);

    $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.system.export'))
        ->assertOk()
        ->assertDownload('content-'.now()->format('Y-m-d').'.json');

    $json = $response->streamedContent();
    expect($json)->toContain('Kept page', 'A question?')
        ->not->toContain('secret-admin@example.com')
        ->not->toContain('secret-sender@example.com')
        ->not->toContain('Trashed page')
        ->not->toContain('created_by')
        ->and(json_decode($json, true)['pages'])->toHaveCount(1)
        ->and(AuditLog::query()->where('action', 'resource.exported')->count())->toBe(1);
});

test('the export carries the markdown body of a translation', function () {
    $admin = User::factory()->admin()->create();
    PageTranslation::factory()->for(Page::factory()->create())->locale('en')->create([
        'title' => 'Markdown page',
        'body' => null,
        'body_markdown' => '# Heading',
    ]);

    $response = $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.system.export'))
        ->assertOk();

    $translation = json_decode($response->streamedContent(), true)['pages'][0]['translations'][0];

    expect($translation['body_markdown'])->toBe('# Heading')
        ->and($translation['body'])->toBeNull();
});

test('the export needs a recently confirmed password', function () {
    $this->actingAs(User::factory()->admin()->create())->get(route('admin.system.export'))
        ->assertRedirect(route('password.confirm'));

    expect(AuditLog::query()->count())->toBe(0);
});

test('editors and viewers cannot export', function (string $role) {
    $this->actingAs(User::factory()->{$role}()->create())->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.system.export'))
        ->assertForbidden();

    expect(AuditLog::query()->count())->toBe(0);
})->with(['editor', 'viewer']);

/** @param  list<Permission>  $permissions */
function exportAccount(array $permissions): User
{
    $role = Role::create(['name' => 'export role']);
    $role->syncPermissions(array_map(fn (Permission $permission): string => $permission->value, $permissions));

    return User::factory()->create()->assignRole($role);
}

test('the export needs the view permission of every section in the archive', function () {
    $required = app(BuildContentExport::class)->requiredPermissions();
    // The archive holds full bodies: listing a section is not enough where
    // viewing a record is a permission of its own.
    expect($required)->toContain(
        Permission::PagesView,
        Permission::ArticlesView,
        Permission::TagsView,
        Permission::FaqsView,
        Permission::MenuItemsView,
        Permission::MediaAssetsView,
    );
    $base = [Permission::PanelAccess, Permission::SiteSettingsView];
    $user = exportAccount([...$base, Permission::SiteSettingsUpdate, ...$required]);
    $role = $user->roles()->sole();
    $this->withSession(['auth.password_confirmed_at' => time()])->withoutMiddleware(ThrottleRequests::class);

    foreach ([Permission::SiteSettingsUpdate, ...$required] as $missing) {
        $role->syncPermissions(array_map(
            fn (Permission $permission): string => $permission->value,
            array_filter([...$base, Permission::SiteSettingsUpdate, ...$required], fn (Permission $permission): bool => $permission !== $missing),
        ));

        $response = $this->actingAs($user->fresh())->get(route('admin.system.export'));
        expect($response->getStatusCode())->toBe(403, $missing->value)
            ->and($response->baseResponse)->not->toBeInstanceOf(StreamedResponse::class);
        $this->get(route('admin.system.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canExportContent', false));
    }

    expect(AuditLog::query()->where('action', 'resource.exported')->count())->toBe(0);

    $role->syncPermissions(array_map(fn (Permission $permission): string => $permission->value, [...$base, Permission::SiteSettingsUpdate, ...$required]));
    $this->actingAs($user->fresh())->get(route('admin.system.export'))->assertOk()->assertDownload();
    $this->get(route('admin.system.index'))->assertInertia(fn (Assert $page) => $page->where('canExportContent', true));
});

test('an account without a section in the archive is refused before the password question', function () {
    $user = exportAccount([Permission::PanelAccess, Permission::SiteSettingsView, Permission::SiteSettingsUpdate]);

    $this->actingAs($user)->get(route('admin.system.export'))->assertForbidden();
});
