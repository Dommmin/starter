<?php

use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Ai\Tools\Chat\ShowSiteTool;
use App\Data\Home\ContactContentData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PricingContentData;
use App\Enums\HomeSectionType;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\ChangeSet;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\LeadMagnet;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\NewsletterSetting;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\SearchConsoleSetting;
use App\Models\Service;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false, 'modules.lead_magnets' => true, 'modules.newsletter' => true, 'modules.faq' => true]);
});

/**
 * An account whose role, made in the panel, holds exactly these permissions.
 */
function targetsAccount(Permission ...$permissions): User
{
    $role = Role::create(['name' => 'role '.Role::query()->count()]);
    $role->syncPermissions(array_map(
        fn (Permission $permission): string => $permission->value,
        [Permission::PanelAccess, ...$permissions],
    ));

    return User::factory()->create()->assignRole($role);
}

const MENU_READER = [Permission::MenuItemsViewAny, Permission::MenuItemsView];
const MENU_EDITOR = [...MENU_READER, Permission::MenuItemsCreate, Permission::MenuItemsUpdate];
const ARTICLE_READER = [Permission::ArticlesViewAny, Permission::ArticlesView];
const ARTICLE_EDITOR = [...ARTICLE_READER, Permission::ArticlesCreate, Permission::ArticlesUpdate];

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function targetMenuPayload(array $overrides): array
{
    return [
        'location' => 'header', 'locale' => 'en', 'parent_id' => null, 'type' => 'page', 'page_id' => null,
        'article_id' => null, 'anchor' => null, 'url' => null, 'label' => 'Label', 'open_in_new_tab' => false,
        ...$overrides,
    ];
}

describe('menu items', function () {
    beforeEach(function () {
        $this->publishedPage = PageTranslation::factory()->published()->create(['title' => 'Published page'])->page_id;
        $this->draftPage = PageTranslation::factory()->draft()->create(['title' => 'Draft page'])->page_id;
        $this->linkedPage = PageTranslation::factory()->draft()->create(['title' => 'Linked draft'])->page_id;
        $this->publishedArticle = ArticleTranslation::factory()->published()->create(['title' => 'Published article'])->article_id;
        $this->draftArticle = ArticleTranslation::factory()->draft()->create(['title' => 'Draft article'])->article_id;
        $this->item = MenuItem::factory()->create(['type' => 'page', 'page_id' => $this->linkedPage, 'url' => null, 'label' => 'Label']);
    });

    test('the choices are the published targets and the current one', function () {
        $this->actingAs(targetsAccount(...MENU_EDITOR));

        $create = $this->get(route('admin.navigation.create'))->assertOk();
        expect(array_column($create->inertiaProps('pages'), 'id'))->toBe([$this->publishedPage])
            ->and(array_column($create->inertiaProps('articles'), 'id'))->toBe([$this->publishedArticle]);

        $edit = $this->get(route('admin.navigation.edit', $this->item))->assertOk();
        expect(array_column($edit->inertiaProps('pages'), 'id'))->toEqualCanonicalizing([$this->publishedPage, $this->linkedPage])
            ->and(array_column($edit->inertiaProps('articles'), 'id'))->toBe([$this->publishedArticle]);
    });

    test('a reader of the menu gets the current target alone', function () {
        $edit = $this->actingAs(targetsAccount(Permission::PagesViewAny, ...MENU_READER))->get(route('admin.navigation.edit', $this->item))->assertOk();

        expect(array_column($edit->inertiaProps('pages'), 'id'))->toBe([$this->linkedPage])
            ->and($edit->inertiaProps('articles'))->toBe([]);
    });

    test('a target that was not offered is refused and the current one stays allowed', function () {
        $this->actingAs(targetsAccount(...MENU_EDITOR));

        $this->post(route('admin.navigation.store'), targetMenuPayload(['page_id' => $this->draftPage]))->assertSessionHasErrors('page_id');
        $this->post(route('admin.navigation.store'), targetMenuPayload(['type' => 'article', 'article_id' => $this->draftArticle]))->assertSessionHasErrors('article_id');
        expect(MenuItem::query()->count())->toBe(1);

        $version = ['updated_at' => $this->item->updated_at?->toIso8601String()];
        $this->put(route('admin.navigation.update', $this->item), targetMenuPayload(['page_id' => $this->draftPage, ...$version]))->assertSessionHasErrors('page_id');
        expect($this->item->fresh()?->page_id)->toBe($this->linkedPage);

        $this->put(route('admin.navigation.update', $this->item), targetMenuPayload(['page_id' => $this->linkedPage, 'label' => 'New label', ...$version]))->assertSessionHasNoErrors();
        expect($this->item->fresh()?->label)->toBe('New label');

        $this->post(route('admin.navigation.store'), targetMenuPayload(['page_id' => $this->publishedPage]))->assertSessionHasNoErrors();
        expect(MenuItem::query()->count())->toBe(2);
    });

    test('whoever lists pages chooses a draft too', function () {
        $this->actingAs(targetsAccount(Permission::PagesViewAny, ...MENU_EDITOR));

        expect($this->get(route('admin.navigation.create'))->inertiaProps('pages'))->toHaveCount(3);
        $this->post(route('admin.navigation.store'), targetMenuPayload(['page_id' => $this->draftPage]))->assertSessionHasNoErrors();
        expect(MenuItem::query()->count())->toBe(2);
    });

    test('the assistant refuses a target its author could not choose', function () {
        $account = targetsAccount(...MENU_EDITOR);
        $context = new ChatToolContext($account, ChangeSet::factory()->create(['user_id' => $account->id]), 'en');

        (new SaveMenuItemDraftTool($context))->handle(new Request(['location' => 'header', 'label' => 'Draft', 'page_id' => $this->draftPage]));
        expect(MenuItem::query()->count())->toBe(1);

        (new SaveMenuItemDraftTool($context))->handle(new Request(['location' => 'header', 'label' => 'Public', 'page_id' => $this->publishedPage]));
        expect(MenuItem::query()->count())->toBe(2);
    });
});

/**
 * A section of the home page or of a page, with the addresses of its editor.
 *
 * @return array{0: HomeSection|PageSection, 1: string, 2: string, 3: list<Permission>, 4: list<Permission>}
 */
function targetSection(string $place, HomeSectionType $type, object $content): array
{
    if ($place === 'home') {
        $section = HomeSection::factory()->ofType($type)->create(['content' => $content]);

        return [
            $section, route('admin.home-sections.edit', $section), route('admin.home-sections.update', $section),
            [Permission::HomeSectionsViewAny, Permission::HomeSectionsView], [Permission::HomeSectionsUpdate],
        ];
    }

    $page = PageTranslation::factory()->create()->page;
    $section = PageSection::query()->create(['page_id' => $page->id, 'locale' => 'en', 'type' => $type, 'position' => 1, 'enabled' => true, 'content' => $content]);

    return [
        $section, route('admin.pages.sections.edit', [$page, $section]), route('admin.pages.sections.update', [$page, $section]),
        [Permission::PagesViewAny, Permission::PagesView], [Permission::PagesUpdate],
    ];
}

test('a section offers published records and the ones it shows, and refuses others', function (string $place, string $kind) {
    $model = $kind === 'projects' ? Project::class : Service::class;
    [$public, $current, $hidden] = array_map(
        fn (bool $published): int => $model::factory()->create(['published' => $published])->id,
        [true, false, false],
    );
    $content = fn (int $id): PortfolioContentData|PricingContentData => $kind === 'projects'
        ? PortfolioContentData::from(['title' => 'Title', 'projectIds' => [$id]])
        : PricingContentData::from(['title' => 'Title', 'items' => [['name' => 'Plan', 'serviceId' => $id]]]);
    $type = $kind === 'projects' ? HomeSectionType::Portfolio : HomeSectionType::Pricing;
    [$section, $editUrl, $updateUrl, $read, $write] = targetSection($place, $type, $content($current));

    $props = $place === 'home' ? $kind : "editor.{$kind}";
    $offered = fn (User $user): array => array_column($this->actingAs($user)->get($editUrl)->assertOk()->inertiaProps($props), 'id');
    $list = $kind === 'projects' ? Permission::ProjectsViewAny : Permission::ServicesViewAny;
    $editor = targetsAccount(...$read, ...$write);
    $lister = targetsAccount($list, ...$read, ...$write);

    expect($offered(targetsAccount($list, ...$read)))->toBe([$current])
        ->and($offered($editor))->toEqualCanonicalizing([$public, $current])
        ->and($offered($lister))->toEqualCanonicalizing([$public, $current, $hidden]);

    $save = fn (User $user, int $id) => $this->actingAs($user)->put($updateUrl, [
        'updated_at' => $section->fresh()?->updated_at?->toIso8601String(), 'content' => $content($id)->toArray(),
    ]);
    $field = $kind === 'projects' ? 'content.projectIds.0' : 'content.items.0.serviceId';

    $save($editor, $hidden)->assertSessionHasErrors($field);
    expect($section->fresh()?->content->toArray())->toBe($content($current)->toArray());

    $save($editor, $current)->assertSessionHasNoErrors();
    $save($editor, $public)->assertSessionHasNoErrors();
    expect($section->fresh()?->content->toArray())->toBe($content($public)->toArray());
    $save($lister, $hidden)->assertSessionHasNoErrors();
})->with(['home', 'page'])->with(['projects', 'services']);

test('another language offers translated names by the same rule', function () {
    [$public, $hidden] = array_map(fn (bool $published): Project => Project::factory()->create(['published' => $published]), [true, false]);
    foreach ([$public, $hidden] as $project) {
        ProjectTranslation::factory()->create(['project_id' => $project->id, 'locale' => 'pl']);
    }
    $section = HomeSection::factory()->ofType(HomeSectionType::Portfolio)->create(['locale' => 'pl', 'content' => PortfolioContentData::from(['title' => 'Title'])]);

    $response = $this->actingAs(targetsAccount(Permission::HomeSectionsViewAny, Permission::HomeSectionsView, Permission::HomeSectionsUpdate))
        ->get(route('admin.home-sections.edit', $section))->assertOk();

    expect(array_column($response->inertiaProps('projects'), 'id'))->toBe([$public->id]);
});

// The built-in editor changes sections without the right to list contact
// forms; the names of the forms are its only way to choose one.
test('whoever may change a contact section chooses any form, and a reader sees only the selected one', function (string $place) {
    [$current, $other] = [ContactForm::factory()->create()->key, ContactForm::factory()->create()->key];
    $content = fn (string $key): ContactContentData => ContactContentData::from(['title' => 'Title', 'formKey' => $key]);
    [$section, $editUrl, $updateUrl, $read, $write] = targetSection($place, HomeSectionType::Contact, $content($current));
    $props = $place === 'home' ? 'contactForms' : 'editor.contactForms';

    $readOnly = $this->actingAs(targetsAccount(...$read))->get($editUrl)->assertOk();
    expect(array_column($readOnly->inertiaProps($props), 'key'))->toBe([$current]);

    foreach ([targetsAccount(...$read, ...$write), User::factory()->editor()->create()] as $editor) {
        $offered = $this->actingAs($editor)->get($editUrl)->assertOk()->inertiaProps($props);
        expect(array_column($offered, 'key'))->toEqualCanonicalizing([$current, $other])
            ->and(array_keys($offered[0]))->toEqualCanonicalizing(['key', 'title']);

        $this->put($updateUrl, [
            'updated_at' => $section->fresh()?->updated_at?->toIso8601String(), 'content' => $content($other)->toArray(),
        ])->assertSessionHasNoErrors();
        expect($section->fresh()?->content->toArray()['formKey'])->toBe($other);

        $section->fresh()?->update(['content' => $content($current)]);
    }

    $this->put($updateUrl, [
        'updated_at' => $section->fresh()?->updated_at?->toIso8601String(), 'content' => $content('missing')->toArray(),
    ])->assertSessionHasErrors('content.formKey');
})->with(['home', 'page']);

test('a material offers only its own file and cover without the right to list the library', function () {
    $file = MediaAsset::factory()->pdf()->clean()->create();
    $cover = MediaAsset::factory()->withVariants()->create();
    $otherFile = MediaAsset::factory()->pdf()->clean()->create();
    $otherCover = MediaAsset::factory()->withVariants()->create();
    $magnet = LeadMagnet::factory()->create(['media_asset_id' => $file->id, 'cover_media_id' => $cover->id]);
    $editor = targetsAccount(Permission::NewsletterViewAny, Permission::NewsletterUpdate);
    $url = route('admin.lead-magnets.edit', $magnet);

    $response = $this->actingAs($editor)->get($url)->assertOk();
    expect(array_column($response->inertiaProps('fileOptions'), 'id'))->toBe([$file->id])
        ->and(array_column($response->inertiaProps('coverOptions'), 'id'))->toBe([$cover->id]);

    $response = $this->actingAs(targetsAccount(Permission::MediaAssetsViewAny, Permission::NewsletterViewAny))->get($url)->assertOk();
    expect(array_column($response->inertiaProps('fileOptions'), 'id'))->toBe([$file->id]);

    $save = fn (User $user, MediaAsset $file, MediaAsset $cover) => $this->actingAs($user)->put(route('admin.lead-magnets.update', $magnet), [
        'updated_at' => $magnet->fresh()?->updated_at?->toIso8601String(),
        'slug' => $magnet->slug,
        'content' => ['en' => ['title' => 'New title', 'description' => 'Text', 'cta_label' => 'Get']],
        'media_asset_id' => $file->id,
        'cover_media_id' => $cover->id,
        'enabled' => true,
    ]);

    $save($editor, $otherFile, $otherCover)->assertSessionHasErrors(['media_asset_id', 'cover_media_id']);
    expect($magnet->fresh()?->media_asset_id)->toBe($file->id)
        ->and($magnet->fresh()?->cover_media_id)->toBe($cover->id);

    $save($editor, $file, $cover)->assertSessionHasNoErrors();
    expect($magnet->fresh()?->titleIn('en'))->toBe('New title');

    $save(targetsAccount(Permission::MediaAssetsViewAny, Permission::NewsletterViewAny, Permission::NewsletterUpdate), $otherFile, $otherCover)->assertSessionHasNoErrors();
    expect($magnet->fresh()?->media_asset_id)->toBe($otherFile->id);
});

test('the newsletter offers only its own welcome file without the right to list the library', function () {
    [$current, $other] = MediaAsset::factory()->pdf()->clean()->count(2)->create()->modelKeys();
    NewsletterSetting::factory()->create(['lead_magnet_media_id' => $current]);
    $editor = targetsAccount(Permission::NewsletterViewAny, Permission::NewsletterUpdate);
    $this->actingAs($editor)->withSession(['auth.password_confirmed_at' => time()]);

    expect(array_column($this->get(route('admin.newsletter.settings.edit'))->assertOk()->inertiaProps('files'), 'id'))->toBe([$current]);

    $save = fn (int $id) => $this->put(route('admin.newsletter.settings.update'), ['delivery' => 'app', 'lead_magnet_media_id' => $id, 'from_name' => 'News']);

    $save($other)->assertSessionHasErrors('lead_magnet_media_id');
    expect(NewsletterSetting::current()->lead_magnet_media_id)->toBe($current);

    $save($current)->assertSessionHasNoErrors();
    expect(NewsletterSetting::current()->from_name)->toBe('News');
});

test('a project offers published services and its own ones', function () {
    [$public, $current, $hidden] = array_map(fn (bool $published): int => Service::factory()->create(['published' => $published])->id, [true, false, false]);
    $project = Project::factory()->create();
    $project->services()->sync([$current]);
    $editor = targetsAccount(Permission::ProjectsViewAny, Permission::ProjectsCreate, Permission::ProjectsUpdate);
    $this->actingAs($editor);

    expect(array_column($this->get(route('admin.projects.create'))->inertiaProps('servicesOptions'), 'id'))->toBe([$public])
        ->and(array_column($this->get(route('admin.projects.edit', $project))->inertiaProps('servicesOptions'), 'id'))->toEqualCanonicalizing([$public, $current]);

    $payload = fn (array $ids): array => ['name' => 'Name', 'slug' => 'another-name', 'published' => true, 'service_ids' => $ids];
    $version = ['updated_at' => $project->updated_at?->toIso8601String()];

    $this->post(route('admin.projects.store'), $payload([$hidden]))->assertSessionHasErrors('service_ids.0');
    $this->put(route('admin.projects.update', $project), [...$payload([$current, $hidden]), ...$version])->assertSessionHasErrors('service_ids.1');
    expect(Project::query()->count())->toBe(1)
        ->and($project->services()->pluck('services.id')->all())->toBe([$current]);

    $this->put(route('admin.projects.update', $project), [...$payload([$current, $public]), ...$version])->assertSessionHasNoErrors();
    expect($project->services()->count())->toBe(2);
});

test('an article offers the tags readers see and its own ones', function () {
    [$public, $current, $hidden] = Tag::factory()->count(3)->create()->modelKeys();
    ArticleTranslation::factory()->published()->create()->article->tags()->sync([$public]);
    ArticleTranslation::factory()->draft()->create()->article->tags()->sync([$hidden]);
    $series = ArticleSeries::factory()->count(2)->create();
    $article = ArticleTranslation::factory()->draft()->create(['title' => 'Own', 'slug' => 'own'])->article;
    $article->tags()->sync([$current]);
    $article->forceFill(['series_id' => $series[0]->id, 'series_part' => 1])->save();
    $ids = fn (string $url, string $prop): array => array_column($this->get($url)->assertOk()->inertiaProps($prop), 'id');
    $edit = route('admin.articles.edit', $article);

    $this->actingAs(targetsAccount(Permission::TagsViewAny, ...ARTICLE_READER));
    expect($ids($edit, 'tagOptions'))->toBe([$current])
        ->and($ids($edit, 'seriesOptions'))->toBe([$series[0]->id]);

    $this->actingAs(targetsAccount(...ARTICLE_EDITOR));
    expect($ids(route('admin.articles.create'), 'tagOptions'))->toBe([$public])
        ->and($ids($edit, 'tagOptions'))->toEqualCanonicalizing([$public, $current])
        ->and($ids($edit, 'seriesOptions'))->toHaveCount(2);

    $payload = fn (array $tags): array => ['tag_ids' => $tags, 'translations' => ['en' => [
        'title' => 'Own', 'slug' => 'own', 'excerpt' => null, 'meta_description' => null, 'body' => null, 'status' => 'draft', 'published_on' => null,
    ]]];
    $version = ['updated_at' => $article->fresh()?->updated_at?->toIso8601String()];
    $count = Article::query()->count();

    $this->post(route('admin.articles.store'), $payload([$hidden]))->assertSessionHasErrors('tag_ids.0');
    $this->put(route('admin.articles.update', $article), [...$payload([$current, $hidden]), ...$version])->assertSessionHasErrors('tag_ids.1');
    expect(Article::query()->count())->toBe($count)
        ->and($article->tags()->pluck('tags.id')->all())->toBe([$current]);

    $this->put(route('admin.articles.update', $article), [...$payload([$current, $public]), ...$version])->assertSessionHasNoErrors();
    expect($article->tags()->count())->toBe(2);
});

test('an article box offers the tags readers see, its own ones and enabled materials', function () {
    [$public, $current, $hidden] = Tag::factory()->count(3)->create()->modelKeys();
    ArticleTranslation::factory()->published()->create()->article->tags()->sync([$public]);
    [$chosen, $other] = LeadMagnet::factory()->count(2)->create()->modelKeys();
    $cta = ArticleCta::factory()->create(['lead_magnet_id' => $chosen]);
    $cta->tags()->sync([$current]);
    $edit = route('admin.article-ctas.edit', $cta);

    $response = $this->actingAs(targetsAccount(Permission::TagsViewAny, ...ARTICLE_READER))->get($edit)->assertOk();
    expect(array_column($response->inertiaProps('tagOptions'), 'id'))->toBe([$current])
        ->and(array_column($response->inertiaProps('magnetOptions'), 'id'))->toBe([$chosen]);

    $response = $this->actingAs(targetsAccount(...ARTICLE_EDITOR))->get($edit)->assertOk();
    expect(array_column($response->inertiaProps('tagOptions'), 'id'))->toEqualCanonicalizing([$public, $current])
        ->and(array_column($response->inertiaProps('magnetOptions'), 'id'))->toEqualCanonicalizing([$chosen, $other]);

    $save = fn (array $tags) => $this->put(route('admin.article-ctas.update', $cta), [
        'updated_at' => $cta->fresh()?->updated_at?->toIso8601String(),
        'content' => ['en' => ['title' => 'Need help?', 'text' => 'We build it.', 'button_label' => 'Contact', 'url' => '/contact']],
        'tag_ids' => $tags, 'enabled' => true, 'is_default' => false, 'sort_order' => 0,
    ]);

    $save([$current, $hidden])->assertSessionHasErrors('tag_ids.1');
    expect($cta->tags()->pluck('tags.id')->all())->toBe([$current]);
    $save([$current, $public])->assertSessionHasNoErrors();
    expect($cta->tags()->count())->toBe(2);
});

test('the assistant shows the site without the sections its author may not list', function (array $permissions, array $counts, array $parts) {
    MenuItem::factory()->create(['label' => 'Hidden menu label']);
    PageTranslation::factory()->draft()->create(['title' => 'Hidden draft page']);
    HomeSection::factory()->create();
    Faq::factory()->create();
    $account = targetsAccount(Permission::SiteSettingsView, ...$permissions);
    $context = new ChatToolContext($account, ChangeSet::factory()->create(['user_id' => $account->id]), 'en');

    $output = (string) (new ShowSiteTool($context))->handle(new Request([]));
    $site = json_decode((string) strstr($output, "\n{"), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($site['counts']))->toBe($counts)
        ->and(array_values(array_intersect(['menu', 'unlinkedPages', 'homeSections'], array_keys($site))))->toBe($parts)
        ->and(str_contains($output, 'Hidden menu label'))->toBe(in_array('menu', $parts, true))
        ->and(str_contains($output, 'Hidden draft page'))->toBe(in_array('unlinkedPages', $parts, true));
})->with([
    'settings alone' => [[], [], []],
    'pages' => [[Permission::PagesViewAny], ['pages'], []],
    'articles' => [[Permission::ArticlesViewAny], ['articles'], []],
    'services' => [[Permission::ServicesViewAny], ['services'], []],
    'questions' => [[Permission::FaqsViewAny], ['faqs'], []],
    'menu' => [[Permission::MenuItemsViewAny], [], ['menu']],
    'menu and pages' => [[Permission::MenuItemsViewAny, Permission::PagesViewAny], ['pages'], ['menu', 'unlinkedPages']],
    'home page' => [[Permission::HomeSectionsViewAny], [], ['homeSections']],
]);

test('internal notes reach only an account that may change the message', function () {
    $message = ContactMessage::factory()->create(['internal_notes' => 'Call after noon']);
    $read = [Permission::ContactMessagesViewAny, Permission::ContactMessagesView];
    $notes = fn (User $user): ?string => $this->actingAs($user)->get(route('admin.contact.show', $message))->assertOk()->inertiaProps('contactMessage.internalNotes');

    expect($notes(targetsAccount(...$read)))->toBeNull()
        ->and($notes(targetsAccount(Permission::ContactMessagesUpdate, ...$read)))->toBe('Call after noon');
});

test('the Search Console property is named only to an account that sees the site settings', function () {
    Http::fake();
    SearchConsoleSetting::factory()->create(['site_url' => 'sc-domain:example.test']);
    $property = fn (User $user): ?string => $this->actingAs($user)->get(route('admin.search-stats.index'))->assertOk()->inertiaProps('connection.siteUrl');

    expect($property(targetsAccount(Permission::PagesViewAny)))->toBeNull()
        ->and($property(targetsAccount(Permission::PagesViewAny, Permission::SiteSettingsView)))->toBe('sc-domain:example.test');
});

test('the dashboard says whether an article is among the planned items', function (bool $article) {
    $this->travelTo(now()->startOfDay()->addHours(9));
    $at = ['status' => 'published', 'published_at' => now()->addHours(3)];
    PageTranslation::factory()->create($at);
    $article && ArticleTranslation::factory()->create($at);

    $attention = $this->actingAs(targetsAccount(Permission::PagesViewAny, Permission::ArticlesViewAny))
        ->get(route('admin.index'))->assertOk()->inertiaProps('overview.attention');

    expect($attention['scheduledSoon'])->toBe($article ? 2 : 1)
        ->and($attention['scheduledSoonInArticles'])->toBe($article);
})->with([true, false]);

/**
 * Every field that takes a target of another section: who writes it, where,
 * the hidden record, and the body with its id.
 *
 * @return array{0: User, 1: string, 2: string, 3: int, 4: Closure(int): array<string, mixed>}
 */
function targetField(string $field): array
{
    $draftArticle = fn (): Article => ArticleTranslation::factory()->draft()->create()->article;
    $hiddenTag = function () use ($draftArticle): int {
        $tag = Tag::factory()->create();
        $draftArticle()->tags()->sync([$tag->id]);

        return $tag->id;
    };
    $file = fn (): int => MediaAsset::factory()->pdf()->clean()->create()->id;
    $magnet = fn (array $values): array => [
        'slug' => 'material', 'content' => ['en' => ['title' => 'Title', 'description' => 'Text', 'cta_label' => 'Get']],
        'media_asset_id' => null, 'cover_media_id' => null, 'enabled' => true, ...$values,
    ];
    $newsletter = fn (): User => targetsAccount(Permission::NewsletterViewAny, Permission::NewsletterUpdate);
    $section = function (string $place, HomeSectionType $type, object $empty, int $hidden, Closure $content): array {
        [, , $url, $read, $write] = targetSection($place, $type, $empty);

        return [targetsAccount(...$read, ...$write), 'PUT', $url, $hidden, fn (int $id): array => ['content' => $content($id)->toArray()]];
    };
    $projects = fn (string $place): array => $section(
        $place, HomeSectionType::Portfolio, PortfolioContentData::from(['title' => 'Title']), Project::factory()->create(['published' => false])->id,
        fn (int $id): PortfolioContentData => PortfolioContentData::from(['title' => 'Title', 'projectIds' => [$id]]),
    );
    $services = fn (string $place): array => $section(
        $place, HomeSectionType::Pricing, PricingContentData::from(['title' => 'Title', 'items' => []]), Service::factory()->create(['published' => false])->id,
        fn (int $id): PricingContentData => PricingContentData::from(['title' => 'Title', 'items' => [['name' => 'Plan', 'serviceId' => $id]]]),
    );

    return match ($field) {
        'menu page' => [targetsAccount(...MENU_EDITOR), 'POST', route('admin.navigation.store'), PageTranslation::factory()->draft()->create()->page_id, fn (int $id): array => targetMenuPayload(['page_id' => $id])],
        'menu article' => [targetsAccount(...MENU_EDITOR), 'POST', route('admin.navigation.store'), $draftArticle()->id, fn (int $id): array => targetMenuPayload(['type' => 'article', 'article_id' => $id])],
        'home projects' => $projects('home'),
        'page projects' => $projects('page'),
        'home services' => $services('home'),
        'page services' => $services('page'),
        'project services' => [
            targetsAccount(Permission::ProjectsViewAny, Permission::ProjectsCreate), 'POST', route('admin.projects.store'),
            Service::factory()->create(['published' => false])->id,
            fn (int $id): array => ['name' => 'Name', 'slug' => 'name', 'published' => true, 'service_ids' => [$id]],
        ],
        'article tags' => [targetsAccount(...ARTICLE_EDITOR), 'POST', route('admin.articles.store'), $hiddenTag(), fn (int $id): array => ['tag_ids' => [$id], 'translations' => ['en' => [
            'title' => 'Own', 'slug' => 'own', 'excerpt' => null, 'meta_description' => null, 'body' => null, 'status' => 'draft', 'published_on' => null,
        ]]]],
        'box tags' => [targetsAccount(...ARTICLE_EDITOR), 'POST', route('admin.article-ctas.store'), $hiddenTag(), fn (int $id): array => [
            'content' => ['en' => ['title' => 'Title', 'text' => 'Text', 'button_label' => 'Go', 'url' => '/contact']],
            'tag_ids' => [$id], 'enabled' => true, 'is_default' => false, 'sort_order' => 0,
        ]],
        'material file' => [$newsletter(), 'POST', route('admin.lead-magnets.store'), $file(), fn (int $id): array => $magnet(['media_asset_id' => $id])],
        'material cover' => [$newsletter(), 'POST', route('admin.lead-magnets.store'), MediaAsset::factory()->withVariants()->create()->id, fn (int $id): array => $magnet(['cover_media_id' => $id])],
        'welcome file' => [$newsletter(), 'PUT', route('admin.newsletter.settings.update'), $file(), fn (int $id): array => ['delivery' => 'app', 'lead_magnet_media_id' => $id]],
    };
}

test('a hidden target and one that does not exist get the same answer', function (string $field, string $key) {
    [$user, $method, $url, $hidden, $body] = targetField($field);
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $answer = fn (int $id): array => $this->json($method, $url, $body($id))->assertUnprocessable()->json();
    $refused = $answer($hidden);

    expect($refused)->toBe($answer(999_999))
        ->and(array_keys($refused['errors']))->toContain($key);
})->with([
    ['menu page', 'page_id'],
    ['menu article', 'article_id'],
    ['home projects', 'content.projectIds.0'],
    ['page projects', 'content.projectIds.0'],
    ['home services', 'content.items.0.serviceId'],
    ['page services', 'content.items.0.serviceId'],
    ['project services', 'service_ids.0'],
    ['article tags', 'tag_ids.0'],
    ['box tags', 'tag_ids.0'],
    ['material file', 'media_asset_id'],
    ['material cover', 'cover_media_id'],
    ['welcome file', 'lead_magnet_media_id'],
]);
