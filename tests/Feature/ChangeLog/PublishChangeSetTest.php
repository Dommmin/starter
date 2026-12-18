<?php

use App\Actions\ChangeLog\DiscardChangeSet;
use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Content\UpdatePage;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Data\Content\PageTranslationInputData;
use App\Enums\AuditAction;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\PublicationStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\ChangeSet;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Laravel\Ai\Tools\Request;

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
