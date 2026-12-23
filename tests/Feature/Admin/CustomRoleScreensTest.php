<?php

use App\Actions\Notifications\NotifyPanel;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\ListContentTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Data\ChangeLog\ChangeSetData;
use App\Enums\PanelNotificationKind;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ChangeSet;
use App\Models\ContactForm;
use App\Models\MediaAsset;
use App\Models\NotFoundLog;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\User;
use App\Support\Assistant\OpenRouterModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'modules.comments' => true]);
});

/**
 * An account whose role, made in the panel, holds exactly these permissions.
 */
function screensAccount(Permission ...$permissions): User
{
    $role = Role::create(['name' => 'role '.Role::query()->count()]);
    $role->syncPermissions(array_map(
        fn (Permission $permission): string => $permission->value,
        [Permission::PanelAccess, ...$permissions],
    ));

    return User::factory()->create()->assignRole($role);
}

test('only an account that deletes redirects removes an entry of the 404 monitor', function () {
    $log = NotFoundLog::query()->create(['path' => '/old-offer', 'hits' => 3, 'last_seen_at' => now()]);
    $reader = screensAccount(Permission::RedirectsViewAny, Permission::RedirectsCreate, Permission::RedirectsUpdate);
    $cleaner = screensAccount(Permission::RedirectsViewAny, Permission::RedirectsDelete);

    $this->actingAs($reader)->get(route('admin.redirects.not-found.index'))
        ->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('canDismiss', false));
    $this->actingAs($reader)->delete(route('admin.redirects.not-found.destroy', $log))->assertForbidden();

    expect($log->fresh()?->hits)->toBe(3);

    $this->actingAs($cleaner)->get(route('admin.redirects.not-found.index'))
        ->assertInertia(fn (Assert $page) => $page->where('canDismiss', true));
    $this->actingAs($cleaner)->delete(route('admin.redirects.not-found.destroy', $log))->assertRedirect();

    expect($log->fresh())->toBeNull();
});

test('the trash opens for one content type and leaves the other one out', function () {
    $page = PageTranslation::factory()->create()->page;
    $article = ArticleTranslation::factory()->create()->article;
    $page->delete();
    $article->delete();
    $account = screensAccount(
        Permission::ArticlesViewAny, Permission::ArticlesView, Permission::ArticlesViewTrashed,
        // Held without the right to see deleted pages.
        Permission::PagesRestore, Permission::PagesForceDelete,
    );

    $this->actingAs($account)->get(route('admin.trash.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->has('items', 1)
            ->where('items.0.type', 'articles')
            ->where('items.0.canRestore', false)
            ->where('items.0.canPurge', false));

    foreach ([['pages', $page->id], ['articles', $article->id]] as [$type, $id]) {
        $this->actingAs($account)->put(route('admin.trash.restore', [$type, $id]))->assertForbidden();
        $this->actingAs($account)->delete(route('admin.trash.destroy', [$type, $id]))->assertForbidden();
    }

    expect(Page::onlyTrashed()->count())->toBe(1)
        ->and(Article::onlyTrashed()->count())->toBe(1);

    $this->actingAs(screensAccount(Permission::PagesViewAny))->get(route('admin.trash.index'))->assertForbidden();
});

test('panel search names an account that cannot be opened without a link', function () {
    User::factory()->create(['name' => 'Bakery owner']);
    Tag::factory()->create(['name' => 'Bakery']);

    $search = fn (User $account): array => $this->actingAs($account)
        ->getJson(route('admin.search', ['q' => 'bakery']))->assertOk()->json('results');

    $reader = $search(screensAccount(Permission::UsersViewAny));
    expect($reader)->toHaveCount(1)
        ->and($reader[0]['label'])->toBe('Bakery owner')
        ->and($reader[0]['url'])->toBeNull();

    expect($search(screensAccount(Permission::UsersViewAny, Permission::UsersUpdate))[0]['url'])->not->toBeNull();
});

test('the quality screen covers only the sections the account sees', function () {
    PageTranslation::factory()->published()->create(['title' => 'Hidden page', 'meta_description' => null]);
    ArticleTranslation::factory()->published()->create(['title' => 'Seen article', 'meta_description' => null]);
    MediaAsset::factory()->clean()->create(['alt' => null, 'original_name' => 'hidden.jpg']);

    $issues = fn (User $account): array => $this->actingAs($account)
        ->get(route('admin.quality.index'))->assertOk()->inertiaProps('issues');

    $listed = $issues(screensAccount(Permission::PagesViewAny, Permission::ArticlesViewAny));
    expect(collect($listed)->pluck('label')->unique()->sort()->values()->all())->toBe(['Hidden page', 'Seen article'])
        ->and(collect($listed)->pluck('editUrl')->filter()->all())->toBe([]);

    $pagesOnly = $issues(screensAccount(Permission::PagesViewAny, Permission::PagesView));
    expect(collect($pagesOnly)->pluck('label')->unique()->all())->toBe(['Hidden page'])
        ->and(collect($pagesOnly)->pluck('editUrl')->filter()->all())->not->toBe([]);
});

test('a notification links to its screen only when the account may open it', function () {
    $moderator = screensAccount(Permission::CommentsModerate);
    $reader = screensAccount(Permission::CommentsModerate, Permission::CommentsViewAny);
    app(NotifyPanel::class)->handle(PanelNotificationKind::CommentPending, 1);

    $url = fn (User $account): ?string => $this->actingAs($account)
        ->getJson(route('admin.notifications.index'))->assertOk()->assertJsonCount(1, 'items')->json('items.0.url');

    expect($url($moderator))->toBeNull()
        ->and($url($reader))->toBe(route('admin.comments.index', absolute: false));
});

test('the assistant links a saved draft only when its author may open it', function () {
    $save = function (User $author): array {
        $set = ChangeSet::factory()->create(['user_id' => $author->id]);
        $tool = new SaveServiceDraftTool(new ChatToolContext($author, $set, 'en'));
        $output = json_decode((string) $tool->handle(new Request(['name' => 'Bread', 'description' => 'Fresh'])), true, flags: JSON_THROW_ON_ERROR);

        return [$output, ChangeSetData::fromSet($set->fresh(), $author)];
    };

    [$output, $data] = $save(screensAccount(Permission::ServicesViewAny, Permission::ServicesCreate));
    expect($output['status'])->toBe('saved')
        ->and($output['editUrl'])->toBeNull()
        ->and($data->entries[0]->editUrl)->toBeNull();

    [$output, $data] = $save(screensAccount(Permission::ServicesViewAny, Permission::ServicesCreate, Permission::ServicesUpdate));
    expect($output['editUrl'])->not->toBeNull()
        ->and($data->entries[0]->editUrl)->not->toBeNull();
});

test('a permission taken away between two tool calls refuses the second one', function () {
    PageTranslation::factory()->create(['title' => 'Secret page']);
    $author = screensAccount(Permission::PagesViewAny, Permission::PagesViewTrashed);
    $tool = new ListContentTool(new ChatToolContext($author, ChangeSet::factory()->create(['user_id' => $author->id]), 'en'));
    $list = fn (string $type): string => (string) $tool->handle(new Request(['type' => $type]));

    expect($list('page'))->toContain('Secret page');

    // Another process edits the role: this one keeps its loaded relations.
    DB::table('role_has_permissions')->where('role_id', $author->roles->sole()->id)->delete();
    Cache::forget(config('permission.cache.key'));

    expect($list('page'))->toContain('Odmowa')->not->toContain('Secret page');
});

test('the tools stop for an account deleted while the assistant works', function () {
    PageTranslation::factory()->create(['title' => 'Secret page']);
    $author = screensAccount(Permission::PagesViewAny);
    $tool = new ListContentTool(new ChatToolContext($author, ChangeSet::factory()->create(['user_id' => $author->id]), 'en'));

    User::query()->whereKey($author->id)->delete();

    expect((string) $tool->handle(new Request(['type' => 'page'])))
        ->toContain('Odmowa')->not->toContain('Secret page');
});

test('an account that only creates lands on the list after saving', function (string $section, string $model, array $permissions, Closure $payload) {
    Notification::fake();
    $values = $payload();
    $before = $model::query()->count();

    $this->actingAs(screensAccount(...$permissions))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route("admin.{$section}.store"), $values)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route("admin.{$section}.index"));

    // The account making the request is one more user.
    expect($model::query()->count())->toBe($before + ($model === User::class ? 2 : 1));
})->with([
    'services' => ['services', Service::class, [Permission::ServicesViewAny, Permission::ServicesCreate], fn () => [
        'name' => 'Bread', 'description' => 'Fresh', 'slug' => 'bread', 'published' => false,
        'cover_media_id' => MediaAsset::factory()->withVariants()->create()->id,
    ]],
    'projects' => ['projects', Project::class, [Permission::ProjectsViewAny, Permission::ProjectsCreate], fn () => [
        'name' => 'Shop', 'problem' => 'Problem', 'solution' => 'Solution', 'outcome' => 'Outcome', 'slug' => 'shop',
        'published' => false, 'cover_media_id' => MediaAsset::factory()->withVariants()->create()->id,
        'service_ids' => [Service::factory()->create(['published' => true])->id],
    ]],
    'redirects' => ['redirects', Redirect::class, [Permission::RedirectsViewAny, Permission::RedirectsCreate], fn () => [
        'source_path' => '/old', 'target' => '/offer', 'status_code' => '301', 'is_active' => true,
    ]],
    'contact forms' => ['contact-forms', ContactForm::class, [Permission::ContactFormsViewAny, Permission::ContactFormsCreate], fn () => [
        'key' => 'event', 'enabled' => true, 'title' => ['en' => 'Event', 'pl' => 'Termin', 'de' => ''],
        'fields' => [['key' => 'guests', 'type' => 'text', 'required' => true, 'label' => ['en' => 'Guests', 'pl' => 'Goście', 'de' => ''], 'options' => '']],
    ]],
    'users' => ['users', User::class, [Permission::UsersViewAny, Permission::UsersCreate], fn () => [
        'name' => 'New', 'email' => 'new@example.com',
    ]],
]);

test('settings screens say whether the account may change them', function (string $route, array $flags) {
    SiteSetting::factory()->create();

    foreach ([[screensAccount(Permission::SiteSettingsView), false], [User::factory()->admin()->create(), true]] as [$account, $expected]) {
        $props = $this->actingAs($account)->get(route($route))->assertOk()->inertiaProps();

        foreach ($flags as $flag) {
            expect(data_get($props, $flag))->toBe($expected, $flag);
        }
    }
})->with([
    'site settings' => ['admin.site-settings.edit', ['canUpdate']],
    'AI' => ['admin.assistant.settings', ['ai.canUpdate']],
    'system' => ['admin.system.index', ['launch.canUpdate', 'push.canUpdate', 'turnstile.canUpdate', 'sms.canUpdate', 'canExportContent', 'canViewPages']],
]);

test('viewing the AI settings never asks a provider with the stored key', function () {
    Http::fake();
    Cache::flush();
    SiteSetting::factory()->create();

    $this->actingAs(screensAccount(Permission::SiteSettingsView))
        ->get(route('admin.assistant.settings', ['provider' => 'openrouter']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('providerModels', fn (Assert $reload) => $reload->where('providerModels', null)));

    // The page itself may ask the local SSR server.
    Http::assertNotSent(fn ($request) => str_starts_with($request->url(), OpenRouterModels::URL));
});
