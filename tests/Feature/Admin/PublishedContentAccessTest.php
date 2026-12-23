<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\Content\ContentBlocks;
use App\Actions\Content\UpdatePage;
use App\Actions\Home\EnsureHomeSections;
use App\Data\Content\PageTranslationInputData;
use App\Enums\ChangeSetSource;
use App\Enums\HomeSectionType;
use App\Enums\Permission;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\ContentBlock;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Role;
use App\Models\Tag;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Content\ContentSnapshots;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * An account that edits pages and articles; with `$publishes` it also
 * publishes them.
 */
function contentWriter(bool $publishes = false): User
{
    $role = Role::create(['name' => $publishes ? 'Publisher' : 'Writer']);
    $role->syncPermissions([
        Permission::PanelAccess->value,
        Permission::PagesViewAny->value,
        Permission::PagesView->value,
        Permission::PagesUpdate->value,
        Permission::ArticlesViewAny->value,
        Permission::ArticlesView->value,
        Permission::ArticlesUpdate->value,
        ...($publishes ? [Permission::PagesPublish->value, Permission::ArticlesPublish->value] : []),
    ]);

    return User::factory()->create()->assignRole($role);
}

/**
 * A page of sections with one translation and two sections in English.
 */
function sectionsPage(PublicationStatus $status): Page
{
    $page = Page::factory()->create(['layout_mode' => 'sections']);
    $translation = PageTranslation::factory()->for($page)->locale('en');
    ($status === PublicationStatus::Published ? $translation->published() : $translation->draft())
        ->create(['title' => "Secret title {$page->id}"]);

    foreach ([1, 2] as $position) {
        $page->sections()->create([
            'locale' => 'en', 'type' => HomeSectionType::Cta, 'position' => $position, 'enabled' => true,
            'content' => EnsureHomeSections::placeholder(HomeSectionType::Cta, 'en'),
        ]);
    }

    return $page->refresh();
}

function firstSection(Page $page): PageSection
{
    return $page->sections()->orderBy('position')->orderBy('id')->firstOrFail();
}

/**
 * Every write of the section screens, as a valid request.
 */
function sendSectionWrite(string $write, Page $page): TestResponse
{
    $section = firstSection($page);

    return match ($write) {
        'store' => test()->post(route('admin.pages.sections.store', $page), ['locale' => 'en', 'type' => 'cta']),
        'update' => test()->put(route('admin.pages.sections.update', [$page, $section]), [
            'updated_at' => $section->updated_at?->toIso8601String(),
            'content' => [...$section->content->toArray(), 'title' => 'New title'],
        ]),
        'visibility' => test()->patch(route('admin.pages.sections.visibility', [$page, $section]), ['enabled' => false]),
        'reorder' => test()->put(route('admin.pages.sections.reorder', $page), [
            'locale' => 'en',
            'order' => $page->sections()->orderByDesc('position')->pluck('id')->all(),
        ]),
        'destroy' => test()->delete(route('admin.pages.sections.destroy', [$page, $section])),
        'share' => test()->post(route('admin.pages.sections.share', [$page, $section]), ['name' => 'Shared']),
        'detach' => test()->post(route('admin.pages.sections.detach', [$page, sharedSection($page)])),
        'insert' => test()->post(route('admin.pages.blocks.insert', $page), ['content_block_id' => ContentBlock::query()->firstOrFail()->id]),
        default => throw new LogicException($write),
    };
}

/** The first section, made to follow a block. */
function sharedSection(Page $page): PageSection
{
    return $page->sections()->whereNotNull('content_block_id')->firstOrFail();
}

/**
 * What the write starts from: `detach` needs a section that follows a block,
 * `insert` a block.
 */
function prepareSectionWrite(string $write, Page $page): void
{
    if ($write === 'detach') {
        app(ContentBlocks::class)->share($page, firstSection($page), 'Shared', User::factory()->editor()->create());
    }

    if ($write === 'insert') {
        ContentBlock::factory()->create(['locale' => 'en']);
    }
}

/**
 * Everything a write of pages, articles, sections or blocks could leave behind.
 *
 * @return array<string, mixed>
 */
function contentState(): array
{
    return collect(['pages', 'page_translations', 'page_sections', 'content_blocks', 'content_revisions', 'articles', 'article_translations', 'audit_logs'])
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->toArray()])
        ->all();
}

/**
 * @return array<string, mixed>
 */
function draftSubmission(Page|Article $record): array
{
    $translation = $record->translations()->where('locale', 'en')->firstOrFail();

    return [
        'updated_at' => $record->refresh()->updated_at?->toIso8601String(),
        'translations' => ['en' => [
            'title' => $translation->title,
            'slug' => $translation->slug,
            'meta_description' => null,
            'body' => null,
            'status' => 'draft',
        ]],
    ];
}

const SECTION_WRITE_NAMES = ['store', 'update', 'visibility', 'reorder', 'destroy', 'share', 'detach', 'insert'];

test('without the publish right no write of the section screens reaches a published page', function (string $write) {
    $page = sectionsPage(PublicationStatus::Published);
    prepareSectionWrite($write, $page);
    $this->actingAs(contentWriter());
    $before = contentState();

    sendSectionWrite($write, $page)->assertForbidden();

    expect(contentState())->toEqual($before);
})->with(SECTION_WRITE_NAMES);

test('without the publish right every write of the section screens works on a draft', function (string $write) {
    $page = sectionsPage(PublicationStatus::Draft);
    prepareSectionWrite($write, $page);
    $this->actingAs(contentWriter());
    $before = contentState();

    sendSectionWrite($write, $page)->assertRedirect()->assertSessionHasNoErrors();

    expect(contentState())->not->toEqual($before);
})->with(SECTION_WRITE_NAMES);

test('with the publish right every write of the section screens works on a published page', function (string $write, Closure $account) {
    $page = sectionsPage(PublicationStatus::Published);
    prepareSectionWrite($write, $page);
    $this->actingAs($account());
    $before = contentState();

    sendSectionWrite($write, $page)->assertRedirect()->assertSessionHasNoErrors();

    expect(contentState())->not->toEqual($before);
})->with(SECTION_WRITE_NAMES)->with([
    'a role with publish' => [fn (): User => contentWriter(publishes: true)],
    'the built-in editor' => [fn (): User => User::factory()->editor()->create()],
]);

test('the sections of a draft language stay editable next to a published one', function () {
    $page = sectionsPage(PublicationStatus::Draft);
    PageTranslation::factory()->for($page)->locale('pl')->published()->create();
    $this->actingAs(contentWriter());

    sendSectionWrite('update', $page)->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('admin.pages.sections.store', $page), ['locale' => 'pl', 'type' => 'cta'])->assertForbidden();

    expect($page->sections()->where('locale', 'pl')->exists())->toBeFalse();
});

test('a shared block used on a published page is not edited or deleted through a draft', function () {
    $draft = sectionsPage(PublicationStatus::Draft);
    $published = sectionsPage(PublicationStatus::Published);
    $editor = User::factory()->editor()->create();
    $block = app(ContentBlocks::class)->share($draft, firstSection($draft), 'Shared', $editor);
    app(ContentBlocks::class)->insert($published, $block, $editor);
    $this->actingAs(contentWriter());
    $before = contentState();

    $response = sendSectionWrite('update', $draft)->assertForbidden();
    $this->delete(route('admin.pages.blocks.destroy', [$draft, $block]))->assertForbidden();

    expect($response->getContent())->not->toContain("Secret title {$published->id}")
        ->and(contentState())->toEqual($before);

    // The draft itself is not live: its own copy may still be hidden or detached.
    sendSectionWrite('visibility', $draft)->assertRedirect();
    sendSectionWrite('detach', $draft)->assertRedirect();
    sendSectionWrite('update', $draft)->assertRedirect()->assertSessionHasNoErrors();

    expect($published->sections()->whereNotNull('content_block_id')->sole()->content->toArray()['title'])->not->toBe('New title');
});

test('a shared block of a published page in the trash needs the publish right', function () {
    $draft = sectionsPage(PublicationStatus::Draft);
    $trashed = sectionsPage(PublicationStatus::Published);
    $editor = User::factory()->editor()->create();
    $section = firstSection($draft);
    $block = app(ContentBlocks::class)->share($draft, $section, 'Shared', $editor);
    $trashedSection = app(ContentBlocks::class)->insert($trashed, $block, $editor);
    $trashed->delete();
    $this->actingAs(contentWriter());
    $before = contentState();

    $response = sendSectionWrite('update', $draft)->assertForbidden();
    $this->get(route('admin.pages.sections.index', [$draft, 'locale' => 'en']))
        ->assertInertia(fn (Assert $assert) => $assert->where('lockedSectionIds', [$section->id]));
    $screen = $this->get(route('admin.pages.sections.edit', [$draft, $section]))
        ->assertInertia(fn (Assert $assert) => $assert->where('editor.can.update', false)->where('blockPublishLocked', true));

    expect($response->getContent())->not->toContain("Secret title {$trashed->id}")
        ->and($screen->getContent())->not->toContain("Secret title {$trashed->id}")
        ->and(contentState())->toEqual($before);

    $this->actingAs(contentWriter(publishes: true));
    sendSectionWrite('update', $draft)->assertRedirect()->assertSessionHasNoErrors();

    expect($block->refresh()->content->toArray()['title'])->toBe('New title')
        ->and($section->refresh()->content->toArray()['title'])->toBe('New title')
        ->and($trashedSection->refresh()->content->toArray()['title'])->toBe('New title');
});

test('a shared block used only on drafts is edited, and an unused one deleted, without the publish right', function () {
    $first = sectionsPage(PublicationStatus::Draft);
    $second = sectionsPage(PublicationStatus::Draft);
    $editor = User::factory()->editor()->create();
    $block = app(ContentBlocks::class)->share($first, firstSection($first), 'Shared', $editor);
    app(ContentBlocks::class)->insert($second, $block, $editor);
    $unused = ContentBlock::factory()->create(['locale' => 'en']);
    $this->actingAs(contentWriter());

    sendSectionWrite('update', $first)->assertRedirect()->assertSessionHasNoErrors();
    $this->delete(route('admin.pages.blocks.destroy', [$first, $unused]))->assertRedirect()->assertSessionHasNoErrors();

    expect($block->refresh()->content->toArray()['title'])->toBe('New title')
        ->and(ContentBlock::query()->whereKey($unused->id)->exists())->toBeFalse();
});

test('a section of another page is still not found', function () {
    $page = sectionsPage(PublicationStatus::Draft);
    $other = sectionsPage(PublicationStatus::Published);

    $this->actingAs(contentWriter())
        ->patch(route('admin.pages.sections.visibility', [$page, firstSection($other)]), ['enabled' => false])
        ->assertNotFound();
});

test('without the publish right a published record does not go back to draft', function (string $kind, Closure $state, Closure $submission) {
    $record = $kind === 'pages'
        ? PageTranslation::factory()->locale('en')->published()->create()->page
        : $state(ArticleTranslation::factory()->locale('en'))->create()->article;
    $this->actingAs(contentWriter());
    $before = contentState();

    $this->put(route("admin.{$kind}.update", $record), $submission($record))->assertForbidden();

    expect(contentState())->toEqual($before);
})->with([
    'page' => ['pages', fn ($factory) => $factory],
    'article' => ['articles', fn ($factory) => $factory->published()],
    'scheduled article' => ['articles', fn ($factory) => $factory->scheduled()],
])->with([
    'saved as draft' => [fn (Page|Article $record): array => draftSubmission($record)],
    'language left out' => [fn (Page|Article $record): array => array_replace_recursive(draftSubmission($record), ['translations' => ['en' => ['title' => '']]])],
    'new text, still published' => [fn (Page|Article $record): array => array_replace_recursive(draftSubmission($record), ['translations' => ['en' => ['title' => 'Changed', 'status' => 'published']]])],
]);

test('a published record goes back to draft with the publish right', function (string $kind, Closure $account) {
    $record = $kind === 'pages'
        ? PageTranslation::factory()->locale('en')->published()->create()->page
        : ArticleTranslation::factory()->locale('en')->published()->create()->article;

    $this->actingAs($account())
        ->put(route("admin.{$kind}.update", $record), draftSubmission($record))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($record->translations()->sole()->status)->toBe(PublicationStatus::Draft);
})->with(['pages', 'articles'])->with([
    'a role with publish' => [fn (): User => contentWriter(publishes: true)],
    'the built-in editor' => [fn (): User => User::factory()->editor()->create()],
]);

test('undoing a recorded step on a page published since needs the publish right', function () {
    $writer = contentWriter();
    $page = PageTranslation::factory()->locale('en')->draft()->create(['title' => 'Before', 'slug' => 'before', 'body' => null])->page;
    $recorder = app(ChangeRecorder::class);
    $set = $recorder->open($writer, ChangeSetSource::Assistant);
    $recorder->update($set, $page, fn (): Page => app(UpdatePage::class)->handle($page, $writer, [
        'en' => new PageTranslationInputData(title: 'After', slug: 'before', metaDescription: null, body: null, bodyMarkdown: null, status: PublicationStatus::Draft),
    ], ['en'], (string) $page->refresh()->updated_at?->toIso8601String()));
    $page->translations()->sole()->update(['status' => PublicationStatus::Published, 'published_at' => now()]);
    $entry = $set->entries()->sole();

    $refused = app(UndoChangeEntry::class)->handle($entry, $writer);

    expect($refused->refused)->toBe([['entryId' => $entry->id, 'reason' => 'forbidden']])
        ->and($page->translations()->sole()->title)->toBe('After');

    $writer->givePermissionTo(Permission::PagesPublish->value);
    $undone = app(UndoChangeEntry::class)->handle($entry, $writer->fresh());

    expect($undone->undone)->toBe([$entry->id])
        ->and($page->translations()->sole()->title)->toBe('Before');
});

test('the section screens tell why a published page is read-only', function () {
    $page = sectionsPage(PublicationStatus::Published);
    $url = route('admin.pages.sections.index', [$page, 'locale' => 'en']);
    $edit = route('admin.pages.sections.edit', [$page, firstSection($page)]);

    $this->actingAs(contentWriter());
    $this->get($url)->assertInertia(fn (Assert $assert) => $assert->where('canUpdate', false)->where('publishLocked', true));
    $this->get($edit)->assertInertia(fn (Assert $assert) => $assert->where('editor.can.update', false)->where('publishLocked', true));

    $this->actingAs(User::factory()->editor()->create());
    $this->get($url)->assertInertia(fn (Assert $assert) => $assert->where('canUpdate', true)->where('publishLocked', false));
    $this->get($edit)->assertInertia(fn (Assert $assert) => $assert->where('editor.can.update', true)->where('publishLocked', false));

    // A viewer lacks the edit right itself, so publication is not the reason.
    $this->actingAs(User::factory()->viewer()->create());
    $this->get($url)->assertInertia(fn (Assert $assert) => $assert->where('canUpdate', false)->where('publishLocked', false));
});

test('a draft lists the sections whose block is live elsewhere as read-only', function () {
    $draft = sectionsPage(PublicationStatus::Draft);
    $published = sectionsPage(PublicationStatus::Published);
    $editor = User::factory()->editor()->create();
    $section = firstSection($draft);
    app(ContentBlocks::class)->insert($published, app(ContentBlocks::class)->share($draft, $section, 'Shared', $editor), $editor);
    $this->actingAs(contentWriter());

    $this->get(route('admin.pages.sections.index', [$draft, 'locale' => 'en']))
        ->assertInertia(fn (Assert $assert) => $assert->where('canUpdate', true)->where('lockedSectionIds', [$section->id]));
    $this->get(route('admin.pages.sections.edit', [$draft, $section]))
        ->assertInertia(fn (Assert $assert) => $assert->where('editor.can.update', false)->where('publishLocked', false)->where('blockPublishLocked', true));
});

test('the editor of a published record is read-only and offers no restore without the publish right', function (string $kind) {
    $record = $kind === 'pages'
        ? PageTranslation::factory()->locale('en')->published()->create()->page
        : ArticleTranslation::factory()->locale('en')->published()->create()->article;
    app(ContentSnapshots::class)->record($record, null);
    $url = route("admin.{$kind}.edit", $record);

    $this->actingAs(contentWriter());
    $this->get($url)->assertInertia(fn (Assert $assert) => $assert
        ->where('can.update', false)
        ->where('can.publishLocked', true)
        ->where('revisions.0.restoreUrl', null));
    $this->get(route("admin.{$kind}.index"))
        ->assertInertia(fn (Assert $assert) => $assert->where('can.update', true)->where('items.0.hasPublished', true));

    $this->actingAs(User::factory()->editor()->create());
    $this->get($url)->assertInertia(fn (Assert $assert) => $assert
        ->where('can.update', true)
        ->where('can.publishLocked', false)
        ->where('revisions.0.restoreUrl', route("admin.{$kind}.revisions.restore", [$record, ContentRevision::query()->sole()->id])));
})->with(['pages', 'articles']);

test('a read-only published article lists only its own series and tags', function () {
    [$own, $other] = ArticleSeries::factory()->count(2)->create();
    [$used, $unused] = Tag::factory()->count(2)->create();
    $public = Article::factory()->has(ArticleTranslation::factory()->published(), 'translations')->create(['series_id' => $other->id]);
    $public->tags()->attach($unused);
    $article = Article::factory()->has(ArticleTranslation::factory()->published(), 'translations')->create(['series_id' => $own->id]);
    $article->tags()->attach($used);

    $this->actingAs(contentWriter())->get(route('admin.articles.edit', $article))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.update', false)
            ->has('seriesOptions', 1)
            ->where('seriesOptions.0.id', $own->id)
            ->has('tagOptions', 1)
            ->where('tagOptions.0.id', $used->id));
});
