<?php

use App\Actions\ChangeLog\DiscardChangeSet;
use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Content\UpdatePage;
use App\Actions\Services\UpdateService;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Data\Content\PageTranslationInputData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\ChatRunStatus;
use App\Enums\HomeSectionType;
use App\Enums\PublicationStatus;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Mockery\MockInterface;

beforeEach(function (): void {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * One message context: the author, the open change set of the message and the
 * language of the panel.
 */
function publishContext(User $user): ChatToolContext
{
    return new ChatToolContext(
        $user,
        app(ChangeRecorder::class)->open($user, ChangeSetSource::Assistant, 'Podsumowanie'),
        'en',
    );
}

/**
 * Run a chat write tool and read its answer.
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function publishDraft(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * A page visitors see, in the language of the tests.
 */
function publishLivePage(): Page
{
    $page = Page::factory()->create();

    PageTranslation::factory()->for($page)->published()->create([
        'locale' => 'en',
        'title' => 'Live page',
        'slug' => 'live-page',
        'body' => null,
        'body_markdown' => 'Old body',
    ]);

    return $page;
}

test('publishing a set makes its new draft page and its hidden service visible', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), [
        'title' => 'Nowa strona',
        'slug' => 'nowa-strona',
        'body_markdown' => 'Treść strony',
    ]);
    $service = publishDraft(new SaveServiceDraftTool($context), ['name' => 'Nowa usługa', 'description' => 'Opis usługi']);
    $set = $context->set;

    $outcome = app(PublishChangeSet::class)->handle($set, $actor);

    $translation = PageTranslation::query()->where('page_id', $page['id'])->firstOrFail();

    expect($outcome->published)->toHaveCount(2)
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($translation->status)->toBe(PublicationStatus::Published)
        ->and($translation->published_at)->not->toBeNull()
        ->and(Service::query()->findOrFail($service['id'])->published)->toBeTrue()
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Published)
        ->and(AuditLog::query()->where('action', AuditAction::ChangeSetPublished)->count())->toBe(1);
});

test('publishing a working copy writes its content on the live page, keeps its address and trashes the copy', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    $output = publishDraft(new SavePageDraftTool($context), [
        'id' => $page->id,
        'title' => 'Nowy tytuł',
        'body_markdown' => 'Nowa treść',
    ]);
    $entry = $context->set->entries()->sole();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($outcome->published)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($original->title)->toBe('Nowy tytuł')
        ->and($original->body_markdown)->toBe('Nowa treść')
        ->and($original->slug)->toBe('live-page')
        ->and($original->status)->toBe(PublicationStatus::Published)
        ->and(Page::withTrashed()->findOrFail($output['id'])->trashed())->toBeTrue();
});

test('a live page a person changed after the copy was made is reported as a conflict and left alone', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);
    $entry = $context->set->entries()->sole();

    // The person edits the live page in the form afterwards.
    $fresh = $page->fresh();
    app(UpdatePage::class)->handle(
        $fresh,
        $actor,
        ['en' => new PageTranslationInputData(
            title: 'Tytuł człowieka',
            slug: 'live-page',
            metaDescription: null,
            body: null,
            bodyMarkdown: 'Treść człowieka',
            status: PublicationStatus::Published,
        )],
        ['en'],
        $fresh->updated_at?->toIso8601String() ?? '',
    );

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['entryId'])->toBe($entry->id)
        ->and($outcome->conflicts[0]['fields'])->toContain('translations.en.title')
        ->and($original->title)->toBe('Tytuł człowieka')
        ->and($original->body_markdown)->toBe('Treść człowieka')
        ->and(Page::withTrashed()->findOrFail($entry->subject_id)->trashed())->toBeFalse();
});

test('a menu item of the set stays hidden when the page it points to conflicts', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);
    $item = publishDraft(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page->id,
    ]);
    $menuEntry = $context->set->entries()->where('subject_type', (new MenuItem)->getMorphClass())->sole();

    $fresh = $page->fresh();
    app(UpdatePage::class)->handle(
        $fresh,
        $actor,
        ['en' => new PageTranslationInputData(
            title: 'Tytuł człowieka',
            slug: 'live-page',
            metaDescription: null,
            body: null,
            bodyMarkdown: 'Treść człowieka',
            status: PublicationStatus::Published,
        )],
        ['en'],
        $fresh->updated_at?->toIso8601String() ?? '',
    );

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->refused)->toBe([['entryId' => $menuEntry->id, 'reason' => 'target_unpublished']])
        ->and(MenuItem::query()->findOrFail($item['id'])->hidden)->toBeTrue();
});

test('an author who lost the publish permission gets a refused entry and no change', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);
    $entry = $context->set->entries()->sole();

    $actor->syncRoles([UserRole::Viewer->value]);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor->fresh());

    $translation = PageTranslation::query()->where('page_id', $page['id'])->firstOrFail();

    expect($outcome->published)->toBe([])
        ->and($outcome->refused)->toBe([['entryId' => $entry->id, 'reason' => 'forbidden']])
        ->and($translation->status)->toBe(PublicationStatus::Draft)
        ->and($translation->published_at)->toBeNull()
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Open);
});

test('discarding a set hides its drafts, deletes its hidden menu items and marks the set discarded', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);
    $service = publishDraft(new SaveServiceDraftTool($context), ['name' => 'Nowa usługa', 'description' => 'Opis usługi']);
    $item = publishDraft(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page['id'],
    ]);

    $outcome = app(DiscardChangeSet::class)->handle($context->set, $actor);

    expect($outcome->undone)->toHaveCount(3)
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and(Page::withTrashed()->findOrFail($page['id'])->trashed())->toBeTrue()
        ->and(Service::query()->findOrFail($service['id'])->published)->toBeFalse()
        ->and(MenuItem::query()->find($item['id']))->toBeNull()
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Discarded)
        ->and(AuditLog::query()->where('action', AuditAction::ChangeSetDiscarded)->count())->toBe(1);
});

test('undoing a published set restores the content of the live page', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    publishDraft(new SavePageDraftTool($context), [
        'id' => $page->id,
        'title' => 'Nowy tytuł',
        'body_markdown' => 'Nowa treść',
    ]);
    $set = $context->set;

    app(PublishChangeSet::class)->handle($set, $actor);
    $outcome = app(UndoChangeSet::class)->handle($set->fresh(), $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($original->title)->toBe('Live page')
        ->and($original->body_markdown)->toBe('Old body');
});

test('another user cannot publish or discard the set', function () {
    $author = User::factory()->editor()->create();
    $context = publishContext($author);
    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);
    $other = User::factory()->editor()->create();

    $this->actingAs($other)->post(route('admin.change-sets.publish', $context->set))->assertForbidden();
    $this->actingAs($other)->post(route('admin.change-sets.discard', $context->set))->assertForbidden();

    expect($context->set->fresh()->status)->toBe(ChangeSetStatus::Open)
        ->and(PageTranslation::query()->where('page_id', $page['id'])->firstOrFail()->status)->toBe(PublicationStatus::Draft);
});

test('the author publishes the set through the route and can neither publish nor discard it again', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);

    $this->actingAs($actor)
        ->post(route('admin.change-sets.publish', $context->set))
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('publishOutcome');

    expect($context->set->fresh()->status)->toBe(ChangeSetStatus::Published)
        ->and(PageTranslation::query()->where('page_id', $page['id'])->firstOrFail()->status)->toBe(PublicationStatus::Published);

    $this->actingAs($actor)->postJson(route('admin.change-sets.publish', $context->set))->assertStatus(422);
    $this->actingAs($actor)->postJson(route('admin.change-sets.discard', $context->set))->assertStatus(422);

    expect(ChangeSet::query()->count())->toBe(1);
});

/**
 * An article visitors see, in the language of the tests.
 */
function publishLiveArticle(): Article
{
    $article = Article::factory()->create();

    ArticleTranslation::factory()->for($article)->published()->create([
        'locale' => 'en',
        'title' => 'Live article',
        'slug' => 'live-article',
        'body' => null,
        'body_markdown' => 'Old body',
    ]);

    return $article;
}

/**
 * A person saves the live page in the form after the copy was made.
 */
function publishHumanEdit(Page $page, User $actor): void
{
    $fresh = $page->fresh();

    app(UpdatePage::class)->handle(
        $fresh,
        $actor,
        ['en' => new PageTranslationInputData(
            title: 'Tytuł człowieka',
            slug: 'live-page',
            metaDescription: null,
            body: null,
            bodyMarkdown: 'Treść człowieka',
            status: PublicationStatus::Published,
        )],
        ['en'],
        $fresh->updated_at?->toIso8601String() ?? '',
    );
}

test('a working copy edited by its own id stays a draft when the live page conflicts', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    $copy = publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Tytuł kopii']);
    publishDraft(new SavePageDraftTool($context), ['id' => $copy['id'], 'title' => 'Tytuł kopii po zmianie']);
    $create = $context->set->entries()->firstOrFail();

    publishHumanEdit($page, $actor);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();
    $copies = PageTranslation::query()->where('page_id', $copy['id'])->get();

    expect($outcome->published)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->conflicts[0]['entryId'])->toBe($create->id)
        ->and($outcome->refused)->toBe([])
        ->and($original->title)->toBe('Tytuł człowieka')
        ->and($original->body_markdown)->toBe('Treść człowieka')
        ->and(Page::withTrashed()->findOrFail($copy['id'])->trashed())->toBeFalse()
        ->and($copies)->not->toBeEmpty()
        ->and($copies->every(fn (PageTranslation $translation): bool => $translation->status === PublicationStatus::Draft))->toBeTrue();
});

test('a working copy edited by its own id publishes its latest content in one result entry', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    $copy = publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Tytuł kopii']);
    publishDraft(new SavePageDraftTool($context), [
        'id' => $copy['id'],
        'title' => 'Tytuł po zmianie',
        'body_markdown' => 'Treść po zmianie',
    ]);
    $create = $context->set->entries()->firstOrFail();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($outcome->published)->toBe([$create->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($original->title)->toBe('Tytuł po zmianie')
        ->and($original->body_markdown)->toBe('Treść po zmianie')
        ->and($original->slug)->toBe('live-page')
        ->and(Page::withTrashed()->findOrFail($copy['id'])->trashed())->toBeTrue();
});

test('a second edit of the same live page reuses the working copy of the set', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    $first = publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Pierwszy tytuł']);
    $second = publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Drugi tytuł']);

    $creates = $context->set->entries()->get()
        ->filter(fn (ChangeEntry $entry): bool => $entry->operation === ChangeOperation::Create);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($second['id'])->toBe($first['id'])
        ->and($creates)->toHaveCount(1)
        ->and($outcome->published)->toHaveCount(1)
        ->and($outcome->refused)->toBe([])
        ->and($original->title)->toBe('Drugi tytuł');
});

test('a set filled with 50 entries still publishes its working copy', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $page = publishLivePage();

    publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);

    // The chat filled the set and told the person to publish it.
    foreach (range(1, 49) as $position) {
        ChangeEntry::factory()->for($context->set)->create([
            'position' => $position,
            'subject_type' => (new Page)->getMorphClass(),
            'subject_id' => 9999,
            'operation' => ChangeOperation::Update,
        ]);
    }

    expect($context->set->entries()->count())->toBe(50);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = PageTranslation::query()->where('page_id', $page->id)->firstOrFail();

    expect($outcome->published)->toHaveCount(1)
        ->and($outcome->refused)->toHaveCount(1)
        ->and($outcome->refused[0]['reason'])->toBe('missing')
        ->and($original->title)->toBe('Nowy tytuł')
        ->and($context->set->entries()->count())->toBe(51)
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Published);
});

test('publishing a working copy of an article writes its content on the live article', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $article = publishLiveArticle();

    $copy = publishDraft(new SaveArticleDraftTool($context), [
        'id' => $article->id,
        'title' => 'Nowy tytuł artykułu',
        'body_markdown' => 'Nowa treść artykułu',
    ]);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $original = ArticleTranslation::query()->where('article_id', $article->id)->firstOrFail();

    expect($outcome->published)->toHaveCount(1)
        ->and($outcome->conflicts)->toBe([])
        ->and($original->title)->toBe('Nowy tytuł artykułu')
        ->and($original->body_markdown)->toBe('Nowa treść artykułu')
        ->and($original->slug)->toBe('live-article')
        ->and($original->status)->toBe(PublicationStatus::Published)
        ->and(Article::withTrashed()->findOrFail($copy['id'])->trashed())->toBeTrue();
});

test('an entry whose record is gone is refused as missing', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);

    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);
    $entry = $context->set->entries()->sole();

    Page::query()->findOrFail($page['id'])->delete();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    expect($outcome->published)->toBe([])
        ->and($outcome->refused)->toBe([['entryId' => $entry->id, 'reason' => 'missing']])
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Open);
});

test('an unexpected failure rolls the whole publish back', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);

    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);
    $service = publishDraft(new SaveServiceDraftTool($context), ['name' => 'Nowa usługa', 'description' => 'Opis usługi']);

    $this->mock(UpdateService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('handle')->andThrow(new RuntimeException('Zapis usługi się nie powiódł'));
    });

    $this->actingAs($actor)->postJson(route('admin.change-sets.publish', $context->set))->assertStatus(422);

    expect(PageTranslation::query()->where('page_id', $page['id'])->firstOrFail()->status)->toBe(PublicationStatus::Draft)
        ->and(Service::query()->findOrFail($service['id'])->published)->toBeFalse()
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Open);
});

test('a set whose chat message is still queued or running cannot be published or discarded', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);

    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);

    $run = ChatMessageRun::factory()->create([
        'user_id' => $actor->id,
        'change_set_id' => $context->set->id,
        'status' => ChatRunStatus::Queued,
    ]);

    foreach ([ChatRunStatus::Queued, ChatRunStatus::Running] as $status) {
        $run->forceFill(['status' => $status])->save();

        $this->actingAs($actor)->postJson(route('admin.change-sets.publish', $context->set))->assertStatus(422);
        $this->actingAs($actor)->postJson(route('admin.change-sets.discard', $context->set))->assertStatus(422);
    }

    expect($context->set->fresh()->status)->toBe(ChangeSetStatus::Open)
        ->and(PageTranslation::query()->where('page_id', $page['id'])->firstOrFail()->status)->toBe(PublicationStatus::Draft);

    $run->forceFill(['status' => ChatRunStatus::Done])->save();

    $this->actingAs($actor)->post(route('admin.change-sets.publish', $context->set))->assertRedirect();

    expect($context->set->fresh()->status)->toBe(ChangeSetStatus::Published);
});

test('undoing the new page of a published set takes it offline without a conflict', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), [
        'title' => 'Nowa strona',
        'slug' => 'nowa-strona',
        'body_markdown' => 'Treść strony',
    ]);
    $set = $context->set;

    app(PublishChangeSet::class)->handle($set, $actor);

    $entry = $set->entries()->where('subject_id', $page['id'])->where('operation', ChangeOperation::Create->value)->firstOrFail();
    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->conflicts)->toBe([])
        ->and($outcome->undone)->toBe([$entry->id])
        ->and(Page::query()->find($page['id']))->toBeNull()
        ->and(Page::onlyTrashed()->find($page['id']))->not->toBeNull();
});

test('a new page a person published while the set is still open is a conflict on undo', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), [
        'title' => 'Nowa strona',
        'slug' => 'nowa-strona',
        'body_markdown' => 'Treść strony',
    ]);
    PageTranslation::query()->where('page_id', $page['id'])->update(['status' => PublicationStatus::Published->value]);

    $entry = $context->set->entries()->where('subject_id', $page['id'])->firstOrFail();
    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->conflicts)->toBe([['entryId' => $entry->id, 'fields' => ['status']]])
        ->and(Page::query()->find($page['id']))->not->toBeNull();
});

test('a page the publish did not make public and a person published later is still a conflict on undo', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $published = publishDraft(new SavePageDraftTool($context), ['title' => 'Strona A', 'slug' => 'strona-a', 'body_markdown' => 'Treść A']);
    $live = publishLivePage();
    $copy = publishDraft(new SavePageDraftTool($context), ['id' => $live->id, 'title' => 'Nowy tytuł']);
    $set = $context->set;

    // A person edits the live page, so its working copy conflicts and stays a draft.
    PageTranslation::query()->where('page_id', $live->id)->update(['title' => 'Tytuł człowieka']);

    $outcome = app(PublishChangeSet::class)->handle($set, $actor);

    expect($outcome->conflicts)->toHaveCount(1)
        ->and($set->fresh()->status)->toBe(ChangeSetStatus::Published);

    // Later the person publishes the copy by hand.
    PageTranslation::query()->where('page_id', $copy['id'])->update(['status' => PublicationStatus::Published->value]);

    $copyEntry = $set->entries()->where('subject_id', $copy['id'])->where('operation', ChangeOperation::Create->value)->firstOrFail();
    $newEntry = $set->entries()->where('subject_id', $published['id'])->where('operation', ChangeOperation::Create->value)->firstOrFail();

    expect(app(UndoChangeEntry::class)->handle($copyEntry, $actor)->conflicts)->toBe([['entryId' => $copyEntry->id, 'fields' => ['status']]])
        ->and(Page::query()->find($copy['id']))->not->toBeNull()
        ->and(app(UndoChangeEntry::class)->handle($newEntry, $actor)->conflicts)->toBe([]);
});

test('a set never publishes a working copy of another set as a page of its own', function () {
    $actor = User::factory()->editor()->create();
    $first = publishContext($actor);
    $second = publishContext($actor);
    $page = publishLivePage();

    $copy = publishDraft(new SavePageDraftTool($first), ['id' => $page->id, 'title' => 'Tytuł kopii']);

    // An entry recorded before the tools refused such edits.
    $entry = ChangeEntry::factory()->for($second->set)->create([
        'position' => 1,
        'subject_type' => (new Page)->getMorphClass(),
        'subject_id' => $copy['id'],
        'operation' => ChangeOperation::Update,
    ]);

    $outcome = app(PublishChangeSet::class)->handle($second->set, $actor);

    expect($outcome->published)->toBe([])
        ->and($outcome->refused)->toBe([['entryId' => $entry->id, 'reason' => 'working_copy_elsewhere']])
        ->and(PageTranslation::query()->where('page_id', $copy['id'])->value('status'))->toBe(PublicationStatus::Draft)
        ->and($second->set->fresh()->status)->toBe(ChangeSetStatus::Open);
});

test('publish and discard read the status of the set again inside their transaction', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona']);

    // A second request already closed the set; this one still holds the old row.
    $stale = ChangeSet::query()->findOrFail($context->set->id);
    ChangeSet::query()->whereKey($stale->id)->update(['status' => ChangeSetStatus::Published->value]);

    expect(fn () => app(PublishChangeSet::class)->handle($stale, $actor))->toThrow(ValidationException::class)
        ->and(fn () => app(DiscardChangeSet::class)->handle($stale, $actor))->toThrow(ValidationException::class)
        ->and(AuditLog::query()->whereIn('action', [AuditAction::ChangeSetPublished->value, AuditAction::ChangeSetDiscarded->value])->count())->toBe(0);
});

test('a page the set created publishes only the languages the set wrote; a language a person added stays a draft', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishDraft(new SavePageDraftTool($context), ['title' => 'Nowa strona', 'slug' => 'nowa-strona', 'body_markdown' => 'Treść']);
    $entry = $context->set->entries()->sole();

    // A person adds a Polish draft before the set is published.
    PageTranslation::factory()->create([
        'page_id' => $page['id'],
        'locale' => 'pl',
        'title' => 'Szkic człowieka',
        'slug' => 'szkic-czlowieka',
        'status' => PublicationStatus::Draft,
        'published_at' => null,
    ]);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $statuses = PageTranslation::query()->where('page_id', $page['id'])->pluck('status', 'locale');

    expect($outcome->published)->toBe([$entry->id])
        ->and($statuses['en'])->toBe(PublicationStatus::Published)
        ->and($statuses['pl'])->toBe(PublicationStatus::Draft)
        ->and($outcome->kept)->toBe([]);
});

test('a draft page of a person the set only edited stays a draft, is reported as kept and the set closes', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->create([
        'locale' => 'en',
        'title' => 'Cennik',
        'slug' => 'cennik',
        'status' => PublicationStatus::Draft,
        'published_at' => null,
    ]);

    publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Cennik poprawiony']);
    $entry = $context->set->entries()->sole();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $translation = PageTranslation::query()->where('page_id', $page->id)->sole();
    $audit = AuditLog::query()->where('action', AuditAction::ChangeSetPublished)->sole();

    expect($entry->operation)->toBe(ChangeOperation::Update)
        ->and($outcome->published)->toBe([])
        ->and($outcome->kept)->toBe([$entry->id])
        ->and($translation->title)->toBe('Cennik poprawiony')
        ->and($translation->status)->toBe(PublicationStatus::Draft)
        ->and($translation->published_at)->toBeNull()
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Published)
        ->and($audit->changes['kept']['new'] ?? null)->toBe(1);
});

test('merging a working copy writes only the languages the set changed and keeps a draft language of the original', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $page = publishLivePage();
    PageTranslation::factory()->for($page)->create([
        'locale' => 'pl',
        'title' => 'Szkic polski',
        'slug' => 'szkic-polski',
        'body' => null,
        'body_markdown' => 'Szkic treści',
        'status' => PublicationStatus::Draft,
        'published_at' => null,
    ]);

    $copy = publishDraft(new SavePageDraftTool($context), ['id' => $page->id, 'title' => 'Nowy tytuł']);

    // A person works on the Polish text of the copy; the set never wrote it.
    PageTranslation::query()->where('page_id', $copy['id'])->where('locale', 'pl')->update(['title' => 'Zmiana w kopii']);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    $translations = PageTranslation::query()->where('page_id', $page->id)->get()->keyBy('locale');

    expect($outcome->published)->toHaveCount(1)
        ->and($translations['en']->title)->toBe('Nowy tytuł')
        ->and($translations['en']->status)->toBe(PublicationStatus::Published)
        ->and($translations['pl']->title)->toBe('Szkic polski')
        ->and($translations['pl']->status)->toBe(PublicationStatus::Draft);
});

test('an unpublished service the set only edited stays unpublished', function () {
    $actor = User::factory()->editor()->create();
    $context = publishContext($actor);
    $service = Service::factory()->create(['name' => 'Ukryta usługa', 'published' => false]);

    publishDraft(new SaveServiceDraftTool($context), ['id' => $service->id, 'name' => 'Nowa nazwa']);
    $entry = $context->set->entries()->sole();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    expect($outcome->published)->toBe([])
        ->and($outcome->kept)->toBe([$entry->id])
        ->and($service->fresh()->name)->toBe('Nowa nazwa')
        ->and($service->fresh()->published)->toBeFalse()
        ->and($context->set->fresh()->status)->toBe(ChangeSetStatus::Published);
});

test('a disabled home section the set filled stays disabled', function () {
    $actor = User::factory()->admin()->create();
    $context = publishContext($actor);
    $section = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);

    publishDraft(new SaveHomeSectionDraftTool($context), ['id' => $section->id, 'content' => '{"title":"Nowy nagłówek"}']);
    $entry = $context->set->entries()->sole();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    expect($entry->operation)->toBe(ChangeOperation::Update)
        ->and($outcome->kept)->toBe([$entry->id])
        ->and($section->fresh()->enabled)->toBeFalse()
        ->and($section->fresh()->content->title)->toBe('Nowy nagłówek');
});
