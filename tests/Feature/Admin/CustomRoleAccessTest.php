<?php

use App\Actions\Content\BuildContentExport;
use App\Data\Home\CtaContentData;
use App\Enums\HomeSectionType;
use App\Enums\Permission;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Comment;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\ContentBlock;
use App\Models\ContentPreviewLink;
use App\Models\ContentRevision;
use App\Models\CustomTheme;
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
use App\Models\Role;
use App\Models\SavedListView;
use App\Models\SearchConsoleSetting;
use App\Models\Service;
use App\Models\SiteSetting;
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
use Inertia\IgnoreFirstLoad;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\ResponseFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        array_filter(Permission::cases(), fn (Permission $permission): bool => $permission !== Permission::PanelAccess && ! in_array($permission, Permission::reserved(), true)),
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
        'customTheme' => CustomTheme::factory()->create(),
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

/**
 * Every write route a section opens to the edit level, and what the full
 * level adds. A route missing here must answer 403, so a new one has to be
 * put on the list on purpose.
 */
const SECTION_WRITES = [
    'pages' => [
        'edit' => [
            'admin.assistant.seo-meta',
            'admin.assistant.text-rewrite',
            'admin.assistant.translation',
            'admin.assistant.chat.send',
            'admin.quality.audit',
            'admin.pages.store',
            'admin.pages.update',
            'admin.pages.duplicate',
            'admin.pages.revisions.restore',
            'admin.pages.preview-links.store',
            'admin.pages.preview-links.destroy',
            'admin.pages.sections.store',
            'admin.pages.sections.reorder',
            'admin.pages.sections.update',
            'admin.pages.sections.visibility',
            'admin.pages.sections.destroy',
            'admin.pages.sections.share',
            'admin.pages.sections.detach',
            'admin.pages.blocks.insert',
            'admin.pages.blocks.destroy',
        ],
        'full' => [
            'admin.pages.destroy',
            'admin.trash.restore',
            'admin.trash.destroy',
        ],
    ],
    'articles' => [
        'edit' => [
            'admin.assistant.chat.send',
            'admin.articles.store',
            'admin.articles.update',
            'admin.articles.duplicate',
            'admin.articles.revisions.restore',
            'admin.articles.preview-links.store',
            'admin.articles.preview-links.destroy',
            'admin.article-ctas.store',
            'admin.article-ctas.update',
            'admin.article-series.store',
            'admin.article-series.update',
        ],
        'full' => [
            'admin.articles.destroy',
            'admin.article-ctas.destroy',
            'admin.article-series.destroy',
        ],
    ],
    'faqs' => [
        'edit' => [
            'admin.assistant.faqs',
            'admin.faqs.store',
            'admin.faqs.store-many',
            'admin.faqs.reorder',
            'admin.faqs.update',
            'admin.faqs.duplicate',
        ],
        'full' => [
            'admin.faqs.destroy',
        ],
    ],
    'tags' => [
        'edit' => [
            'admin.tags.store',
            'admin.tags.update',
        ],
        'full' => [
            'admin.tags.destroy',
        ],
    ],
    'menu_items' => [
        'edit' => [
            'admin.navigation.store',
            'admin.navigation.reorder',
            'admin.navigation.update',
            'admin.navigation.items.show-item',
        ],
        'full' => [
            'admin.navigation.destroy',
        ],
    ],
    'home_sections' => [
        'edit' => [
            'admin.home-sections.reorder',
            'admin.home-sections.update',
            'admin.home-sections.visibility',
        ],
        'full' => [],
    ],
    'media_assets' => [
        'edit' => [
            'admin.assistant.media-alt-text',
            'admin.media.store',
            'admin.media.update',
        ],
        'full' => [
            'admin.media.destroy',
        ],
    ],
    'contact_messages' => [
        'edit' => [
            'admin.assistant.contact-reply',
            'admin.contact.update',
            'admin.contact.retry',
        ],
        'full' => [
            'admin.contact.destroy',
            'admin.contact.destroy-many',
        ],
    ],
    'contact_forms' => [
        'edit' => [
            'admin.contact-forms.store',
            'admin.contact-forms.update',
        ],
        'full' => [
            'admin.contact-forms.destroy',
        ],
    ],
    'comments' => [
        'edit' => [
            'admin.comments.approve',
            'admin.comments.hide',
        ],
        'full' => [
            'admin.comments.destroy',
        ],
    ],
    'newsletter' => [
        'edit' => [
            'admin.newsletter.settings.update',
            'admin.newsletter.settings.test',
            'admin.lead-magnets.store',
            'admin.lead-magnets.update',
        ],
        'full' => [
            'admin.lead-magnets.destroy',
            'admin.newsletter.destroy',
            'admin.articles.newsletter.store',
        ],
    ],
    'site_settings' => [
        'edit' => [
            'admin.assistant.theme',
            'admin.site-settings.update',
            'admin.system.publication.update',
            'admin.system.maintenance.update',
            'admin.system.ai.update',
            'admin.system.ai.destroy',
            'admin.system.push.update',
            'admin.system.push.destroy',
            'admin.system.turnstile.update',
            'admin.system.turnstile.destroy',
            'admin.system.sms.update',
            'admin.system.sms.destroy',
            'admin.system.sms.test',
            'admin.system.test-mail.store',
            'admin.search-stats.connection.update',
            'admin.search-stats.connection.destroy',
            'admin.themes.preview.store',
            'admin.themes.preview.destroy',
            'admin.themes.draft.preview',
            'admin.themes.draft.store',
            'admin.themes.store',
            'admin.themes.update',
            'admin.themes.destroy',
        ],
        'full' => [],
    ],
    'projects' => [
        'edit' => [
            'admin.projects.reorder',
            'admin.projects.store',
            'admin.projects.update',
        ],
        'full' => [
            'admin.projects.destroy',
            'admin.projects.destroy-many',
        ],
    ],
    'services' => [
        'edit' => [
            'admin.records.revisions.restore',
            'admin.services.reorder',
            'admin.services.store',
            'admin.services.update',
        ],
        'full' => [
            'admin.services.destroy',
            'admin.services.destroy-many',
        ],
    ],
    'redirects' => [
        'edit' => [
            'admin.redirects.store',
            'admin.redirects.update',
        ],
        'full' => [
            'admin.redirects.destroy',
            'admin.redirects.destroy-many',
            'admin.redirects.not-found.destroy',
            'admin.import.preview',
            'admin.import.store',
        ],
    ],
    'users' => [
        'edit' => [
            'admin.users.store',
            'admin.users.update',
        ],
        'full' => [
            'admin.users.destroy',
        ],
    ],
    'roles' => [
        'edit' => [],
        'full' => [
            'admin.roles.store',
            'admin.roles.update',
            'admin.roles.destroy',
        ],
    ],
    'audit_logs' => [
        'edit' => [],
        'full' => [],
    ],
    'system' => [
        'edit' => [],
        'full' => [],
    ],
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
    expect(array_column(app(PermissionCatalog::class)->sections(), 'id'))->toEqualCanonicalizing(catalogSectionIds())
        ->and(array_keys(SECTION_WRITES))->toEqualCanonicalizing(catalogSectionIds())
        // The technical status has no records of its own.
        ->and([...array_keys(hiddenTitles()), 'system'])->toEqualCanonicalizing(catalogSectionIds());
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

    $open = OWN_ACCOUNT_ROUTES;
    $statuses = [];

    foreach (array_diff_key(panelWriteRoutes(), $open) as $name => $route) {
        $statuses[$name] = $this->json($route->methods()[0], panelUrl($route, $records), refusedPayload($name, $records))->status();
    }

    expect(array_filter($statuses, fn (int $status): bool => $status !== 403))->toBe([])
        ->and(storedState($records))->toBe($before);
})->with(catalogSectionIds());

test('a role writes only on the routes listed for its section', function (string $sectionId, string $level) {
    $records = panelRecords();
    $this->actingAs(accountWithLevel($sectionId, $level))->withSession(['auth.password_confirmed_at' => time()]);
    $before = storedState($records);

    $open = [...SECTION_WRITES[$sectionId]['edit'], ...($level === 'full' ? SECTION_WRITES[$sectionId]['full'] : [])];
    $status = fn (RoutingRoute $route): int => $this->json(
        $route->methods()[0],
        panelUrl($route, $records),
        refusedPayload((string) $route->getName(), $records),
    )->status();

    $refused = array_map($status, array_diff_key(panelWriteRoutes(), OWN_ACCOUNT_ROUTES, array_flip($open)));

    expect(array_filter($refused, fn (int $code): bool => $code !== 403))->toBe([])
        ->and(storedState($records))->toBe($before);

    // The list holds no route that is closed after all, and none breaks.
    $allowed = array_map($status, Arr::only(panelWriteRoutes(), $open));

    expect(array_keys($allowed))->toEqualCanonicalizing($open)
        ->and(array_filter($allowed, fn (int $code): bool => $code === 403 || $code >= 500))->toBe([]);
})->with(catalogSectionIds())->with(['edit', 'full']);

// The two tests above leave these routes out of their loops.
test('the routes of the own account do not break for a panel role', function () {
    $records = panelRecords();
    $this->actingAs(accountWithLevel('tags', 'view'))->withSession(['auth.password_confirmed_at' => time()]);

    $broken = [];
    foreach (Arr::only(panelWriteRoutes(), array_keys(OWN_ACCOUNT_ROUTES)) as $name => $route) {
        $status = $this->json($route->methods()[0], panelUrl($route, $records))->status();
        if ($status >= 500) {
            $broken[$name] = $status;
        }
    }

    expect(array_keys(Arr::only(panelWriteRoutes(), array_keys(OWN_ACCOUNT_ROUTES))))
        ->toEqualCanonicalizing(array_keys(OWN_ACCOUNT_ROUTES))
        ->and($broken)->toBe([]);
});

test('every route under the panel address has a name these tests can see', function () {
    $unnamed = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => ($route->uri() === 'admin' || str_starts_with($route->uri(), 'admin/'))
            && ! str_starts_with((string) $route->getName(), 'admin.'))
        ->map(fn (RoutingRoute $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->values()
        ->all();

    expect($unnamed)->toBe([]);
});

test('the editor of a section opens for the edit level and never offers a change to the view level', function (string $sectionId) {
    [$routeName, $viewStatus] = SECTION_EDITORS[$sectionId];
    $records = panelRecords();
    $url = panelUrl(Route::getRoutes()->getByName($routeName), $records);

    $this->actingAs(accountWithLevel($sectionId, 'edit'))->get($url)->assertOk();
    $this->actingAs(accountWithLevel($sectionId, 'view'))->get($url)->assertStatus($viewStatus);
})->with(array_keys(SECTION_EDITORS));

/** Flags that stay true for a view level because the action behind them is reading. */
const READING_FLAGS = ['preview', 'view', 'viewTrashed'];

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
    // Most addresses repeat on many screens; each is opened once.
    $statuses = [];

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
            $statuses[$address] ??= $this->actingAs($user)->get($address)->status();

            if ($statuses[$address] === 403) {
                $refused[] = $route->getName().' '.$address;
            }
        }
    }

    expect(['changes' => $granted, 'addresses' => $refused])->toBe(['changes' => [], 'addresses' => []]);
})->with(catalogSectionIds());

/**
 * Routes that give a role titles of other sections on purpose: the sections
 * and the reason. With a permission as the third element, only a role that
 * holds it gets them.
 *
 * @var array<string, array{0: list<string>, 1: string, 2?: Permission}>
 */
const SHARED_TITLES = [
    'admin.users.index' => [['roles'], 'an account is listed and filtered by its role'],
    'admin.users.create' => [['roles'], 'a new account is given a role'],
    'admin.users.edit' => [['roles'], 'an account is given another role'],
    // Decided on 2026-12-23. A role that only views gets the selected form alone.
    'admin.home-sections.edit' => [['contact_forms'], 'the built-in editor chooses a form by its name without the right to list forms', Permission::HomeSectionsUpdate],
    'admin.pages.sections.edit' => [['contact_forms'], 'the built-in editor chooses a form by its name without the right to list forms', Permission::PagesUpdate],
];

/** Part of every title below; the searches of the panel look for it. */
const HIDDEN_WORD = 'zqhidden';

/**
 * One record nobody but its section should read, per section, with the text
 * that gives it away. Unpublished wherever the model has a status.
 *
 * @return array<string, list<string>>
 */
function hiddenTitles(): array
{
    $titles = [];
    $title = function (string $sectionId, string $what = 'title') use (&$titles): string {
        return $titles[$sectionId][] = HIDDEN_WORD.str_replace('_', '', $sectionId).$what;
    };

    PageTranslation::factory()->draft()->create(['title' => $title('pages')]);
    PageTranslation::factory()->draft()->create(['title' => $title('pages', 'trashed')])->page->delete();
    ContentBlock::factory()->create(['name' => $title('pages', 'block')]);
    ArticleTranslation::factory()->draft()->create(['title' => $title('articles')]);
    ArticleTranslation::factory()->draft()->create(['title' => $title('articles', 'trashed')])->article->delete();
    ArticleSeries::factory()->create(['name' => ['en' => $title('articles', 'series')]]);
    ArticleCta::factory()->create(['enabled' => false, 'content' => ['en' => ['title' => $title('articles', 'cta'), 'text' => 'Text', 'button_label' => 'Go', 'url' => '/contact']]]);
    Faq::factory()->create(['published' => false, 'question' => $title('faqs')]);
    Tag::factory()->create(['name' => ['en' => $title('tags')]]);
    MenuItem::factory()->create(['hidden' => true, 'label' => $title('menu_items')]);
    HomeSection::factory()->ofType(HomeSectionType::Cta)->create(['content' => CtaContentData::from(['title' => $title('home_sections')])]);
    MediaAsset::factory()->withVariants()->create(['original_name' => $title('media_assets')]);
    MediaAsset::factory()->pdf()->clean()->create(['original_name' => $title('media_assets', 'file')]);
    ContactMessage::factory()->create(['name' => $title('contact_messages'), 'message' => $title('contact_messages', 'text'), 'internal_notes' => $title('contact_messages', 'notes')]);
    ContactForm::factory()->create(['title' => ['en' => $title('contact_forms')]]);
    SiteSetting::factory()->create(['contact_recipients' => [$title('site_settings').'@example.test']]);
    SearchConsoleSetting::factory()->create(['site_url' => 'https://'.$title('site_settings', 'console').'.test/']);
    CustomTheme::factory()->create(['name' => $title('site_settings', 'theme')]);
    Project::factory()->create(['published' => false, 'name' => $title('projects')]);
    Service::factory()->create(['published' => false, 'name' => $title('services')]);
    Redirect::factory()->create(['source_path' => '/'.$title('redirects')]);
    NotFoundLog::query()->create(['path' => '/'.$title('redirects', 'missing'), 'hits' => 9, 'last_seen_at' => now()]);
    Comment::factory()->pending()->create(['body' => $title('comments')]);
    NewsletterSubscriber::factory()->create(['email' => $title('newsletter').'@example.test']);
    LeadMagnet::factory()->create(['enabled' => false, 'content' => ['en' => ['title' => $title('newsletter', 'material'), 'description' => 'Text', 'cta_label' => 'Get']]]);
    AuditLog::factory()->create(['changes' => ['en.title' => ['old' => 'Old', 'new' => $title('audit_logs')]]]);
    User::factory()->create(['name' => $title('users')]);
    Role::create(['name' => $title('roles')]);

    return $titles;
}

/**
 * Remembers which props of the last page come only on demand (deferred and
 * optional ones), because the page itself does not name them all.
 */
class OnDemandProps extends ResponseFactory
{
    /** @var list<string> */
    public array $names = [];

    public string $component = '';

    public function render($component, $props = []): Response
    {
        $all = [...$this->getShared(), ...(is_array($props) ? $props : [])];
        $this->names = array_keys(array_filter($all, fn (mixed $prop): bool => $prop instanceof IgnoreFirstLoad));
        $this->component = (string) $component;

        return parent::render($component, $props);
    }
}

test('no route gives a role the titles of another section', function (string $sectionId, string $level) {
    $records = panelRecords();
    $titles = Arr::except(hiddenTitles(), $sectionId);
    $user = accountWithLevel($sectionId, $level);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    $found = [];
    $broken = [];
    $asked = [];
    $onDemand = new OnDemandProps;
    Inertia::swap($onDemand);

    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn (RoutingRoute $route): bool => str_starts_with((string) $route->getName(), 'admin.')
        && in_array('GET', $route->methods(), true));

    foreach ($routes as $route) {
        $url = panelUrl($route, $records);
        $onDemand->names = [];
        $response = $this->get($url);
        $text = '';

        // A search answers only when asked for something.
        if (! ($response->baseResponse->original ?? null) instanceof View) {
            $response = $this->get($url.(str_contains($url, '?') ? '&' : '?').http_build_query(['q' => HIDDEN_WORD, 'search' => HIDDEN_WORD, 'locale' => 'en']));
        }

        if ($response->getStatusCode() >= 500) {
            $broken[] = $route->getName().' '.$response->getStatusCode();
        }

        if ($response->getStatusCode() === 200 && $onDemand->names !== []) {
            $rest = $this->get($url, [
                'X-Inertia' => 'true',
                'X-Inertia-Version' => $onDemand->getVersion(),
                'X-Inertia-Partial-Component' => $onDemand->component,
                'X-Inertia-Partial-Data' => implode(',', $onDemand->names),
            ]);
            $text = (string) $rest->getContent();
            $asked[$route->getName()] = array_keys(Arr::only((array) $rest->json('props'), $onDemand->names));

            if ($rest->getStatusCode() !== 200) {
                $broken[] = $route->getName().' on demand '.$rest->getStatusCode();
            }
        }

        if ($response->getStatusCode() !== 200 || $response->baseResponse instanceof BinaryFileResponse) {
            continue;
        }

        $text .= $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : (string) $response->getContent();

        [$shared, , $holding] = (SHARED_TITLES[(string) $route->getName()] ?? [[], '']) + [2 => null];

        if ($holding !== null && ! $user->hasPermission($holding)) {
            $shared = [];
        }

        foreach (Arr::flatten(Arr::except($titles, $shared)) as $title) {
            if (str_contains($text, $title)) {
                $found[] = $route->getName().' '.$title;
            }
        }
    }

    expect(['titles' => $found, 'broken' => $broken])->toBe(['titles' => [], 'broken' => []])
        // Proof that the props sent only on demand were read at all.
        ->and($asked)->toBe(match ($sectionId) {
            'pages' => ['admin.search-stats.index' => ['report']],
            'site_settings' => ['admin.assistant.settings' => ['providerModels']],
            default => [],
        });
})->with(catalogSectionIds())->with(['view', 'full']);

test('the archive holds only the sections whose view permission it asks for', function () {
    panelRecords();
    $titles = hiddenTitles();
    $required = app(BuildContentExport::class)->requiredPermissions();
    $role = Role::create(['name' => 'archivist']);
    $role->syncPermissions([
        Permission::PanelAccess->value,
        Permission::SiteSettingsUpdate->value,
        ...array_map(fn (Permission $permission): string => $permission->value, $required),
    ]);

    $archive = $this->actingAs(User::factory()->create()->assignRole($role))
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.system.export'))
        ->assertOk()
        ->streamedContent();

    $exported = array_keys(array_filter(
        $titles,
        fn (array $texts): bool => array_any($texts, fn (string $text): bool => str_contains($archive, $text)),
    ));
    $asked = array_values(array_unique(array_map(fn (Permission $permission): string => Str::before($permission->value, '.'), $required)));

    expect($exported)->toEqualCanonicalizing($asked);
});
