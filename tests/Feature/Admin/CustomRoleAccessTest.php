<?php

use App\Enums\HomeSectionType;
use App\Enums\Permission;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Comment;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\ContentBlock;
use App\Models\ContentPreviewLink;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\NewsletterSubscriber;
use App\Models\NotFoundLog;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Redirect;
use App\Models\SavedListView;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use App\Support\Permissions\PermissionCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'modules.faq' => true,
        'modules.comments' => true,
        'modules.newsletter' => true,
        'modules.lead_magnets' => true,
        'assistant.enabled' => true,
        'assistant.features' => array_fill_keys(array_keys(config('assistant.features')), true),
        'assistant.monthly_token_budget' => 1_000,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
    Http::fake();
    Queue::fake();
    $this->withoutMiddleware(ThrottleRequests::class);
});

/**
 * Ids of the catalog sections, known before the application boots.
 *
 * @return list<string>
 */
function catalogSectionIds(): array
{
    return array_values(array_unique(array_map(
        fn (Permission $permission): string => $permission === Permission::HorizonView ? 'system' : Str::before($permission->value, '.'),
        array_filter(Permission::cases(), fn (Permission $permission): bool => $permission !== Permission::PanelAccess),
    )));
}

/**
 * An account whose role, made in the panel, holds one level of one section.
 * A section without the level leaves the account with the panel alone.
 */
function accountWithLevel(string $sectionId, string $level): User
{
    $catalog = app(PermissionCatalog::class);
    $section = collect($catalog->sections())->firstWhere('id', $sectionId);
    $role = Role::create(['name' => "{$sectionId} {$level}"]);
    $role->syncPermissions([...$catalog->normalize($section->{$level}), Permission::PanelAccess->value]);

    return User::factory()->create()->assignRole($role);
}

/**
 * One record for every route parameter of the panel. Trashed records stand
 * for the `{type}/{id}` routes of the trash.
 *
 * @return array<string, Model>
 */
function panelRecords(): array
{
    $page = PageTranslation::factory()->create()->page;
    $article = ArticleTranslation::factory()->create()->article;
    $trashed = PageTranslation::factory()->create()->page;
    $trashed->delete();
    $owner = User::factory()->admin()->create();
    $set = ChangeSet::factory()->for($owner)->create();

    return [
        'page' => $page,
        'article' => $article,
        'trashed' => $trashed,
        'pageSection' => PageSection::query()->create([
            'page_id' => $page->id,
            'locale' => 'en',
            'type' => HomeSectionType::Hero,
            'position' => 1,
            'enabled' => true,
            'content' => HomeSection::factory()->ofType(HomeSectionType::Hero)->make()->content,
        ]),
        'contentBlock' => ContentBlock::factory()->create(),
        'revision' => ContentRevision::factory()->create(),
        'previewLink' => ContentPreviewLink::factory()->create(),
        'cta' => ArticleCta::factory()->create(),
        'series' => ArticleSeries::factory()->create(),
        'tag' => Tag::factory()->create(),
        'faq' => Faq::factory()->create(),
        'service' => Service::factory()->create(),
        'project' => Project::factory()->create(),
        'homeSection' => HomeSection::factory()->ofType(HomeSectionType::Hero)->create(),
        'menuItem' => MenuItem::factory()->create(),
        'mediaAsset' => MediaAsset::factory()->clean()->create(),
        'redirect' => Redirect::factory()->create(),
        'notFoundLog' => NotFoundLog::query()->create(['path' => '/missing', 'hits' => 3, 'last_seen_at' => now()]),
        'contactMessage' => ContactMessage::factory()->create(),
        'contactForm' => ContactForm::factory()->create(),
        'comment' => Comment::factory()->create(),
        'subscriber' => NewsletterSubscriber::factory()->create(),
        'leadMagnet' => LeadMagnet::factory()->create(),
        'user' => User::factory()->create(),
        'role' => Role::create(['name' => 'Another role']),
        'savedListView' => SavedListView::factory()->for($owner)->create(),
        'changeSet' => $set,
        'changeEntry' => ChangeEntry::factory()->for($set)->create(),
    ];
}

/**
 * @param  array<string, Model>  $records
 */
function panelUrl(RoutingRoute $route, array $records): string
{
    $name = (string) $route->getName();
    $values = [
        'type' => str_starts_with($name, 'admin.trash.') ? 'pages' : 'service',
        'id' => str_starts_with($name, 'admin.trash.') ? $records['trashed']->getKey() : $records['service']->getKey(),
        'module' => 'redirects',
        'provider' => 'openai',
        'contentLocale' => 'en',
        'notification' => (string) Str::uuid(),
    ];

    $parameters = [];

    foreach ($route->parameterNames() as $parameter) {
        if ($parameter === 'conversation') {
            continue;
        }

        $parameters[$parameter] = $values[$parameter] ?? ($records[$parameter] ?? throw new LogicException("Add a record for {{$parameter}} of {$name} to panelRecords()."))->getKey();
    }

    return route($name, $parameters);
}

/**
 * Routes of the panel that change something, by name.
 *
 * @return array<string, RoutingRoute>
 */
function panelWriteRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'admin.') && ! in_array('GET', $route->methods(), true))
        ->keyBy(fn (RoutingRoute $route): string => (string) $route->getName())
        ->all();
}

/**
 * The stored state of every record, to prove that a refusal changed nothing.
 *
 * @param  array<string, Model>  $records
 * @return array<string, array<string, mixed>|null>
 */
function storedState(array $records): array
{
    return array_map(function (Model $record): ?array {
        return $record->newQueryWithoutScopes()->find($record->getKey())?->getAttributes();
    }, $records);
}

/**
 * What a route needs in its body before it authorises: bulk deletion checks
 * every record, the assistant the type of content, the import a valid file.
 *
 * @param  array<string, Model>  $records
 * @return array<string, mixed>
 */
function refusedPayload(string $routeName, array $records): array
{
    $record = match ($routeName) {
        'admin.contact.destroy-many' => $records['contactMessage'],
        'admin.redirects.destroy-many' => $records['redirect'],
        'admin.services.destroy-many' => $records['service'],
        'admin.projects.destroy-many' => $records['project'],
        default => null,
    };

    return match (true) {
        $record !== null => ['ids' => [$record->getKey()]],
        $routeName === 'admin.import.preview' => ['file' => UploadedFile::fake()->createWithContent('rows.csv', "source_path,target_url\n/a,/b\n")],
        $routeName === 'admin.import.store' => ['token' => str_repeat('a', 40)],
        default => ['subject' => 'page'],
    };
}

/** Write routes that concern only the signed-in account, so every panel account may use them. */
const OWN_ACCOUNT_ROUTES = [
    'admin.dashboard.layout.update' => 'own dashboard layout',
    'admin.dashboard.layout.destroy' => 'own dashboard layout',
    'admin.notifications.read-all' => 'own notifications',
    'admin.notifications.read' => 'own notifications; an unknown one is a 404',
    'admin.notifications.destroy-read' => 'own notifications',
    'admin.saved-views.store' => 'own saved list views',
];

/** Write routes a view level opens, with the reason. */
const VIEW_LEVEL_WRITES = [
    'contact_messages' => [
        'admin.assistant.contact-reply' => 'suggests a reply and stores nothing',
    ],
];

/** Routes with the DELETE method that belong to editing, with the reason. */
const EDIT_LEVEL_DELETES = [
    'pages' => [
        'admin.pages.sections.destroy' => 'a part of the page content',
        'admin.pages.blocks.destroy' => 'a part of the page content',
        'admin.pages.preview-links.destroy' => 'withdraws a shared preview',
    ],
    'articles' => [
        'admin.articles.preview-links.destroy' => 'withdraws a shared preview',
    ],
    'site_settings' => [
        'admin.system.ai.destroy' => 'clears a setting',
        'admin.system.push.destroy' => 'clears a setting',
        'admin.system.turnstile.destroy' => 'clears a setting',
        'admin.system.sms.destroy' => 'clears a setting',
        'admin.search-stats.connection.destroy' => 'clears a setting',
        'admin.themes.preview.destroy' => 'ends the own theme preview',
    ],
    'newsletter' => [
        'admin.lead-magnets.destroy' => 'materials follow the newsletter settings',
    ],
];

/** Routes other than DELETE that only the full level opens. */
const FULL_LEVEL_WRITES = [
    'admin.trash.restore',
    'admin.import.preview',
    'admin.import.store',
    'admin.articles.newsletter.store',
    'admin.roles.store',
    'admin.roles.update',
];

/** Screens with an editor: the route and what each level finds there. */
const SECTION_EDITORS = [
    'pages' => ['admin.pages.edit', 200],
    'articles' => ['admin.articles.edit', 200],
    'faqs' => ['admin.faqs.edit', 200],
    'tags' => ['admin.tags.edit', 200],
    'menu_items' => ['admin.navigation.edit', 200],
    'home_sections' => ['admin.home-sections.edit', 200],
    'media_assets' => ['admin.media.edit', 200],
    'contact_messages' => ['admin.contact.show', 200],
    'site_settings' => ['admin.site-settings.edit', 200],
    // These sections have no `view` permission: the list is the read-only view.
    'contact_forms' => ['admin.contact-forms.edit', 403],
    'projects' => ['admin.projects.edit', 403],
    'services' => ['admin.services.edit', 403],
    'redirects' => ['admin.redirects.edit', 403],
    'newsletter' => ['admin.newsletter.settings.edit', 403],
    'users' => ['admin.users.edit', 403],
];

/**
 * @param  array<string, mixed>  $menu
 * @return list<string>
 */
function servedMenuHrefs(array $menu): array
{
    $walk = function (array $items) use (&$walk): array {
        $hrefs = [];

        foreach ($items as $item) {
            array_push($hrefs, $item['href'], ...$walk($item['children']));
        }

        return $hrefs;
    };

    return $walk([...array_merge(...array_column($menu['groups'], 'items')), ...$menu['footer']]);
}

test('the datasets cover every section of the catalog', function () {
    expect(array_column(app(PermissionCatalog::class)->sections(), 'id'))->toEqualCanonicalizing(catalogSectionIds());
});

test('every entry of the served menu opens', function (string $sectionId, string $level) {
    panelRecords();
    $user = accountWithLevel($sectionId, $level);
    $menu = $this->actingAs($user)->get(route('admin.index'))->assertOk()->inertiaProps('adminMenu');

    $statuses = [];

    foreach (servedMenuHrefs($menu) as $href) {
        $statuses[$href] = $this->actingAs($user)->get($href)->status();
    }

    expect(array_filter($statuses, fn (int $status): bool => $status !== 200))->toBe([]);
})->with(catalogSectionIds())->with(['view', 'edit', 'full']);

test('a view-only role changes nothing on any route', function (string $sectionId) {
    $records = panelRecords();
    $user = accountWithLevel($sectionId, 'view');
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $before = storedState($records);

    $open = [...OWN_ACCOUNT_ROUTES, ...(VIEW_LEVEL_WRITES[$sectionId] ?? [])];
    $statuses = [];

    foreach (array_diff_key(panelWriteRoutes(), $open) as $name => $route) {
        $statuses[$name] = $this->json($route->methods()[0], panelUrl($route, $records), refusedPayload($name, $records))->status();
    }

    expect(array_filter($statuses, fn (int $status): bool => $status !== 403))->toBe([])
        ->and(storedState($records))->toBe($before);
})->with(catalogSectionIds());

test('a role that edits deletes nothing and gets no other full-level route', function (string $sectionId) {
    $records = panelRecords();
    $user = accountWithLevel($sectionId, 'edit');
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $before = storedState($records);

    $open = [...OWN_ACCOUNT_ROUTES, ...(EDIT_LEVEL_DELETES[$sectionId] ?? [])];
    $routes = array_filter(
        array_diff_key(panelWriteRoutes(), $open),
        fn (RoutingRoute $route, string $name): bool => in_array('DELETE', $route->methods(), true) || in_array($name, FULL_LEVEL_WRITES, true),
        ARRAY_FILTER_USE_BOTH,
    );

    $statuses = [];

    foreach ($routes as $name => $route) {
        $statuses[$name] = $this->json($route->methods()[0], panelUrl($route, $records), refusedPayload($name, $records))->status();
    }

    expect(array_filter($statuses, fn (int $status): bool => $status !== 403))->toBe([])
        ->and(storedState($records))->toBe($before);
})->with(catalogSectionIds());

test('the exceptions name existing routes', function () {
    $names = array_keys(panelWriteRoutes());
    $listed = [
        ...array_keys(OWN_ACCOUNT_ROUTES),
        ...array_keys(array_merge(...array_values(VIEW_LEVEL_WRITES))),
        ...array_keys(array_merge(...array_values(EDIT_LEVEL_DELETES))),
        ...FULL_LEVEL_WRITES,
    ];

    expect(array_values(array_diff($listed, $names)))->toBe([]);
});

test('the editor of a section opens for the edit level and never offers a change to the view level', function (string $sectionId) {
    [$routeName, $viewStatus] = SECTION_EDITORS[$sectionId];
    $records = panelRecords();
    $url = panelUrl(Route::getRoutes()->getByName($routeName), $records);

    $this->actingAs(accountWithLevel($sectionId, 'edit'))->get($url)->assertOk();
    $this->actingAs(accountWithLevel($sectionId, 'view'))->get($url)->assertStatus($viewStatus);
})->with(array_keys(SECTION_EDITORS));

/** Flags that stay true for a view level because the action behind them is reading. */
const READING_FLAGS = ['suggestReply', 'preview', 'view', 'viewTrashed'];

/**
 * Every `can…` flag and member of a `can` object in the props that is true.
 *
 * @return list<string>
 */
function grantedFlags(mixed $props, string $path = ''): array
{
    if (! is_array($props)) {
        return [];
    }

    $granted = [];

    foreach ($props as $key => $value) {
        $here = ltrim("{$path}.{$key}", '.');

        if ($value === true && (preg_match('/^can[A-Z]/', (string) $key) === 1 || Str::afterLast($path, '.') === 'can')
            && ! in_array($key, READING_FLAGS, true)) {
            $granted[] = $here;
        }

        array_push($granted, ...grantedFlags($value, $here));
    }

    return $granted;
}

/**
 * Every address of a panel screen in the props.
 *
 * @return list<string>
 */
function panelAddresses(mixed $props): array
{
    if (is_string($props)) {
        $path = Str::startsWith($props, url('/admin').'/') ? Str::after($props, url('/')) : $props;

        return preg_match('#^/admin/[^\s]+$#', $path) === 1 ? [$path] : [];
    }

    return is_array($props) ? array_merge(...array_values(array_map(panelAddresses(...), $props))) : [];
}

/** Screens that answer with something else than a page of the panel. */
const NOT_SCREENS = [
    'admin.pages.preview', 'admin.articles.preview', // signed
    'admin.media.download', 'admin.media.preview', // files
    'admin.contact.export', 'admin.newsletter.export', 'admin.system.export', // files
    'admin.themes.styles', // stylesheet
];

test('no screen offers a view-only role a change or an address it may not open', function (string $sectionId) {
    $records = panelRecords();
    $user = accountWithLevel($sectionId, 'view');
    $granted = [];
    $refused = [];

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'admin.')
        && in_array('GET', $route->methods(), true)
        && ! in_array($route->getName(), NOT_SCREENS, true));

    foreach ($routes as $route) {
        $response = $this->actingAs($user)->get(panelUrl($route, $records));

        if ($response->status() !== 200 || ! $response->original instanceof View) {
            expect($response->status())->toBeIn([200, 302, 403, 404], (string) $route->getName());

            continue;
        }

        $props = Arr::except($response->inertiaProps(), ['adminMenu', 'auth', 'errors', 'locales']);

        foreach (grantedFlags($props) as $flag) {
            $granted[] = $route->getName().' '.$flag;
        }

        foreach (array_unique(panelAddresses($props)) as $address) {
            if ($this->actingAs($user)->get($address)->status() === 403) {
                $refused[] = $route->getName().' '.$address;
            }
        }
    }

    expect(['changes' => $granted, 'addresses' => $refused])->toBe(['changes' => [], 'addresses' => []]);
})->with(catalogSectionIds());
