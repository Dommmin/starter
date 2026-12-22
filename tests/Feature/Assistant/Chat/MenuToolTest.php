<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\Navigation\CreateMenuItem;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Data\Navigation\MenuItemInputData;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\ChangeSet;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Navigation\PublicNavigation;
use App\Support\Assistant\ChatPlaybooks;
use Laravel\Ai\Tools\Request;

/**
 * One message context: the author of the message, the change set of the
 * message and the language the panel shows.
 */
function menuToolContext(User $user, string $locale = 'en'): ChatToolContext
{
    return new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), $locale);
}

/**
 * Run the tool and read its answer.
 *
 * @param  array<string, mixed>  $arguments
 * @return array<string, mixed>
 */
function saveMenuItem(object $tool, array $arguments): array
{
    return json_decode((string) $tool->handle(new Request($arguments)), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Ids of the header menu entries visitors see.
 *
 * @return list<int>
 */
function publicHeaderIds(string $locale = 'en'): array
{
    return array_column(app(PublicNavigation::class)->for(MenuLocation::Header, $locale), 'id');
}

test('creates a hidden menu item that stays out of the public menu', function () {
    $context = menuToolContext(User::factory()->editor()->create());
    $page = Page::factory()->create();

    $output = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page->id,
    ]);

    $item = MenuItem::query()->findOrFail($output['id']);
    $entry = $context->set->entries()->sole();

    expect($output['status'])->toBe('saved')
        ->and($output['editUrl'])->toContain('/admin/navigation/')
        ->and($item->hidden)->toBeTrue()
        ->and($item->label)->toBe('Nowa pozycja')
        ->and($item->type)->toBe(MenuItemType::Page)
        ->and($item->locale)->toBe('en')
        ->and($entry->operation)->toBe(ChangeOperation::Create)
        ->and($entry->subject_id)->toBe($item->id)
        ->and($entry->after['_visibility'])->toBe('hidden')
        ->and(publicHeaderIds())->not->toContain($item->id);
});

test('creates a hidden external link and refuses a link with an unsafe scheme', function () {
    $context = menuToolContext(User::factory()->editor()->create());

    $saved = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'footer',
        'label' => 'Zewnetrzny',
        'url' => 'https://example.com/o-nas',
    ]);
    $unsafe = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'footer',
        'label' => 'Skrypt',
        'url' => 'javascript:alert(1)',
    ]);

    $item = MenuItem::query()->findOrFail($saved['id']);

    expect($saved['status'])->toBe('saved')
        ->and($item->type)->toBe(MenuItemType::External)
        ->and($item->location)->toBe(MenuLocation::Footer)
        ->and($item->open_in_new_tab)->toBeFalse()
        ->and($item->hidden)->toBeTrue()
        ->and($unsafe['status'])->toBe('refused')
        ->and(MenuItem::query()->count())->toBe(1)
        ->and($context->set->entries()->count())->toBe(1);
});

test('a hidden item and the children of a hidden parent stay out of the public menu', function () {
    $visible = MenuItem::factory()->create(['label' => 'Widoczna']);
    $hiddenChild = MenuItem::factory()->childOf($visible)->create(['label' => 'Ukryta', 'hidden' => true]);
    $hiddenParent = MenuItem::factory()->create(['label' => 'Ukryty rodzic', 'hidden' => true]);
    $childOfHidden = MenuItem::factory()->childOf($hiddenParent)->create(['label' => 'Dziecko ukrytego']);

    expect(publicHeaderIds())->toBe([$visible->id])
        ->and(publicHeaderIds())->not->toContain($hiddenChild->id)
        ->and(publicHeaderIds())->not->toContain($childOfHidden->id)
        ->and(publicHeaderIds())->not->toContain($hiddenParent->id);
});

test('refuses anything but exactly one valid target and records nothing', function () {
    $context = menuToolContext(User::factory()->editor()->create());
    $page = Page::factory()->create();

    $none = saveMenuItem(new SaveMenuItemDraftTool($context), ['location' => 'header', 'label' => 'Bez celu']);
    $both = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Dwa cele',
        'page_id' => $page->id,
        'url' => 'https://example.com',
    ]);
    $missing = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nie ma strony',
        'page_id' => 999999,
    ]);
    $location = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'sidebar',
        'label' => 'Zla lokalizacja',
        'page_id' => $page->id,
    ]);
    $label = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => str_repeat('a', 121),
        'page_id' => $page->id,
    ]);

    expect($none['status'])->toBe('refused')
        ->and($both['status'])->toBe('refused')
        ->and($missing['status'])->toBe('refused')
        ->and($location['status'])->toBe('refused')
        ->and($label['status'])->toBe('refused')
        ->and(MenuItem::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('refuses a viewer and writes nothing', function () {
    $context = menuToolContext(User::factory()->viewer()->create());
    $page = Page::factory()->create();

    $output = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page->id,
    ]);

    expect($output['status'])->toBe('refused')
        ->and($output['message'])->toContain('Odmowa')
        ->and(MenuItem::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('never changes an existing visible item', function () {
    $context = menuToolContext(User::factory()->editor()->create());
    $existing = MenuItem::factory()->create(['label' => 'Istniejaca', 'position' => 3]);
    $page = Page::factory()->create();

    saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page->id,
    ]);

    $fresh = $existing->fresh();

    expect($fresh->label)->toBe('Istniejaca')
        ->and($fresh->position)->toBe(3)
        ->and($fresh->hidden)->toBeFalse()
        ->and(publicHeaderIds())->toContain($existing->id);
});

test('undoing a created menu item hides it and undoing the undo shows it again', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = User::factory()->editor()->create();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $item = $recorder->create($set, fn (): MenuItem => app(CreateMenuItem::class)->handle(
        $actor,
        MenuLocation::Header,
        'en',
        new MenuItemInputData(null, MenuItemType::External, null, null, null, 'https://example.com', 'Zewnetrzny', false),
    ));
    $entry = $set->entries()->sole();

    $first = app(UndoChangeEntry::class)->handle($entry, $actor);
    $undoSet = ChangeSet::query()->findOrFail($first->undoSetId);

    expect($first->undone)->toBe([$entry->id])
        ->and($first->conflicts)->toBe([])
        ->and($first->refused)->toBe([])
        ->and(MenuItem::query()->whereKey($item->id)->exists())->toBeTrue()
        ->and($item->fresh()->hidden)->toBeTrue()
        ->and($undoSet->entries()->sole()->after['_visibility'])->toBe('hidden')
        ->and(publicHeaderIds())->not->toContain($item->id);

    $second = app(UndoChangeEntry::class)->handle($undoSet->entries()->sole(), $actor);

    expect($second->undone)->toHaveCount(1)
        ->and($second->conflicts)->toBe([])
        ->and($item->fresh()->hidden)->toBeFalse()
        ->and(publicHeaderIds())->toContain($item->id);
});

test('undoing an item the chat created keeps it hidden without a conflict', function () {
    $user = User::factory()->editor()->create();
    $context = menuToolContext($user);
    $page = Page::factory()->create();

    $output = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nowa pozycja',
        'page_id' => $page->id,
    ]);
    $entry = $context->set->entries()->sole();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $user);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and(MenuItem::query()->findOrFail($output['id'])->hidden)->toBeTrue()
        ->and(publicHeaderIds())->not->toContain($output['id']);
});

test('a list target creates a hidden list item without a page', function (string $list, MenuItemType $type) {
    $context = menuToolContext(User::factory()->editor()->create());

    $output = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Lista',
        'list' => $list,
    ]);

    $item = MenuItem::query()->findOrFail($output['id']);

    expect($output['status'])->toBe('saved')
        ->and($item->type)->toBe($type)
        ->and($item->page_id)->toBeNull()
        ->and($item->article_id)->toBeNull()
        ->and($item->hidden)->toBeTrue()
        ->and(publicHeaderIds())->not->toContain($item->id);
})->with([
    'articles' => ['articles', MenuItemType::ArticleIndex],
    'services' => ['services', MenuItemType::ServiceIndex],
    'projects' => ['projects', MenuItemType::ProjectIndex],
]);

test('a list target together with another target, or an unknown list, is refused', function () {
    $context = menuToolContext(User::factory()->editor()->create());
    $page = Page::factory()->create();

    $both = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Dwa cele',
        'list' => 'articles',
        'page_id' => $page->id,
    ]);
    $unknown = saveMenuItem(new SaveMenuItemDraftTool($context), [
        'location' => 'header',
        'label' => 'Nieznana',
        'list' => 'comments',
    ]);

    expect($both['status'])->toBe('refused')
        ->and($both['message'])->toBe(SaveMenuItemDraftTool::TARGET)
        ->and($unknown['status'])->toBe('refused')
        ->and(MenuItem::query()->count())->toBe(0)
        ->and($context->set->entries()->count())->toBe(0);
});

test('the blog playbook points the menu to the article list', function () {
    expect(ChatPlaybooks::text('blog_posts'))->toContain('list=articles')
        ->and(ChatPlaybooks::text('blog_posts'))->toContain('do not create a placeholder page');
});
