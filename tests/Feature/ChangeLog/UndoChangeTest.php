<?php

use App\Actions\ChangeLog\UndoChangeEntry;
use App\Actions\ChangeLog\UndoChangeSet;
use App\Actions\Content\CreatePage;
use App\Actions\Content\DeletePage;
use App\Actions\Faqs\CreateFaq;
use App\Actions\Navigation\CreateMenuItem;
use App\Actions\Navigation\UpdateMenuItem;
use App\Actions\Services\CreateService;
use App\Actions\Services\UpdateService;
use App\Data\Content\PageTranslationInputData;
use App\Data\Navigation\MenuItemInputData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Enums\PublicationStatus;
use App\Models\AuditLog;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Content\ContentSnapshots;

/**
 * The author of the recorded changes.
 */
function undoActor(): User
{
    return User::factory()->editor()->create();
}

/**
 * The author of the recorded changes, with every permission the panel knows.
 */
function undoAdmin(): User
{
    return User::factory()->admin()->create();
}

/**
 * A page created by the program through the real action.
 */
function undoCreatePage(ChangeRecorder $recorder, ChangeSet $set, User $actor, string $title = 'Nowa strona'): Page
{
    return $recorder->create($set, fn (): Page => app(CreatePage::class)->handle($actor, [
        'pl' => new PageTranslationInputData(
            title: $title,
            slug: 'nowa-strona',
            metaDescription: null,
            body: null,
            bodyMarkdown: 'Tresc strony',
            status: PublicationStatus::Draft,
        ),
    ]));
}

/**
 * A published service the recorder can update.
 */
function undoService(string $name = 'Stara nazwa', string $slug = 'stara-nazwa'): Service
{
    return Service::factory()->create([
        'name' => $name,
        'description' => 'Opis uslugi',
        'slug' => $slug,
        'published' => true,
    ]);
}

/**
 * The service with the given fields changed through the real action.
 */
function undoUpdateService(Service $service, array $attributes, User $actor): Service
{
    return app(UpdateService::class)->handle(
        $service,
        $attributes,
        $service->updated_at?->toIso8601String() ?? '',
        null,
        $actor,
    );
}

/**
 * A menu item created by the program through the real action.
 */
function undoCreateMenuItem(ChangeRecorder $recorder, ChangeSet $set, User $actor, ?int $parentId = null, ?int $pageId = null): MenuItem
{
    return $recorder->create($set, fn (): MenuItem => app(CreateMenuItem::class)->handle(
        $actor,
        MenuLocation::Header,
        'pl',
        $pageId === null
            ? new MenuItemInputData($parentId, MenuItemType::External, null, null, null, 'https://example.com', 'Zewnetrzny', false)
            : new MenuItemInputData($parentId, MenuItemType::Page, $pageId, null, null, null, null, false),
    ));
}

test('undoing a created page moves it to the trash', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoAdmin();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    $undoSet = ChangeSet::query()->findOrFail($outcome->undoSetId);
    $undoEntry = $undoSet->entries()->sole();

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($page->fresh()->trashed())->toBeTrue()
        ->and($entry->fresh()->undone_at)->not->toBeNull()
        ->and($undoSet->source)->toBe(ChangeSetSource::Undo)
        ->and($undoSet->reverts_change_set_id)->toBe($set->id)
        ->and($undoEntry->operation)->toBe(ChangeOperation::Update)
        ->and($undoEntry->after['_visibility'])->toBe('trashed');
});

test('undoing created service, faq and home section hides them', function (Closure $create, Closure $hidden) {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $record = $recorder->create($set, fn () => $create($actor));
    $entry = $set->entries()->sole();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($hidden($record->fresh()))->toBeTrue()
        ->and(ChangeSet::query()->findOrFail($outcome->undoSetId)->entries()->sole()->after['_visibility'])->toBe('hidden');
})->with([
    'service' => [
        fn (User $actor): Service => app(CreateService::class)->handle([
            'name' => 'Nowa usluga',
            'description' => 'Opis uslugi',
            'slug' => 'nowa-usluga',
            'published' => true,
        ], null, $actor),
        fn (Service $service): bool => $service->published === false,
    ],
    'faq' => [
        fn (User $actor): Faq => app(CreateFaq::class)->handle([
            'question' => 'Nowe pytanie?',
            'answer' => 'Odpowiedz',
            'published' => true,
        ], $actor),
        fn (Faq $faq): bool => $faq->published === false,
    ],
    'home section' => [
        fn (): HomeSection => HomeSection::factory()->ofType(HomeSectionType::Hero)->enabled()->create(),
        fn (HomeSection $section): bool => $section->enabled === false,
    ],
]);

test('undoing a created menu item hides it', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $item = undoCreateMenuItem($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    $undoEntry = ChangeSet::query()->findOrFail($outcome->undoSetId)->entries()->sole();

    expect($outcome->undone)->toBe([$entry->id])
        ->and(MenuItem::query()->whereKey($item->id)->exists())->toBeTrue()
        ->and($item->fresh()->hidden)->toBeTrue()
        ->and($undoEntry->operation)->toBe(ChangeOperation::Update)
        ->and($undoEntry->before)->toEqual($entry->after)
        ->and($undoEntry->after['_visibility'])->toBe('hidden');
});

test('undoing an update restores before', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();
    $before = $recorder->snapshot($service->fresh());

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nowa nazwa'], $actor));
    $entry = $set->entries()->sole();
    $replaced = app(ContentSnapshots::class)->capture($service->fresh());

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    $undoEntry = ChangeSet::query()->findOrFail($outcome->undoSetId)->entries()->sole();

    expect($outcome->undone)->toBe([$entry->id])
        ->and($recorder->snapshot($service->fresh()))->toEqual($before)
        ->and($undoEntry->after)->toEqual($entry->before)
        ->and(ContentRevision::query()
            ->where('subject_type', $service->getMorphClass())
            ->where('subject_id', $service->id)
            ->get()
            ->contains(fn (ContentRevision $revision): bool => $revision->snapshot == $replaced))->toBeTrue();
});

test('a manual edit after the step blocks the undo until it is forced', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    $entry = $set->entries()->sole();

    // The person edits the same field in the form afterwards.
    undoUpdateService($service->fresh(), ['name' => 'Nazwa człowieka'], $actor);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([['entryId' => $entry->id, 'fields' => ['name']]])
        ->and($outcome->refused)->toBe([])
        ->and($outcome->undoSetId)->toBeNull()
        ->and($service->fresh()->name)->toBe('Nazwa człowieka')
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and(ChangeEntry::query()->count())->toBe(1);

    $forced = app(UndoChangeEntry::class)->handle($entry, $actor, null, true);

    expect($forced->undone)->toBe([$entry->id])
        ->and($forced->conflicts)->toBe([])
        ->and($service->fresh()->name)->toBe('Stara nazwa')
        ->and($entry->fresh()->undone_at)->not->toBeNull();
});

test('undoing a set hides the menu item before the page goes to the trash', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoAdmin();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $item = undoCreateMenuItem($recorder, $set, $actor, pageId: $page->id);
    [$pageEntry, $menuEntry] = $set->entries()->get()->all();

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([$menuEntry->id, $pageEntry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and(MenuItem::query()->whereKey($item->id)->exists())->toBeTrue()
        ->and($item->fresh()->hidden)->toBeTrue()
        ->and($page->fresh()->trashed())->toBeTrue()
        ->and($set->fresh()->undone_at)->not->toBeNull()
        ->and($set->fresh()->undone_by)->toBe($actor->id);
});

test('a skipped menu item keeps the page it points to alive', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $item = undoCreateMenuItem($recorder, $set, $actor, pageId: $page->id);
    [$pageEntry, $menuEntry] = $set->entries()->get()->all();

    // The person adds a sub-item under the item the program created.
    app(CreateMenuItem::class)->handle(
        $actor,
        MenuLocation::Header,
        'pl',
        new MenuItemInputData($item->id, MenuItemType::External, null, null, null, 'https://example.com', 'Podpozycja', false),
    );

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([['entryId' => $menuEntry->id, 'fields' => ['children']]])
        ->and($outcome->refused)->toBe([['entryId' => $pageEntry->id, 'reason' => 'dependency']])
        ->and(MenuItem::query()->whereKey($item->id)->exists())->toBeTrue()
        ->and($page->fresh()->trashed())->toBeFalse()
        ->and($set->fresh()->undone_at)->toBeNull();
});

test('undoing the undo set brings the original step back', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    $afterOriginal = $recorder->snapshot($service->fresh());

    $first = app(UndoChangeSet::class)->handle($set, $actor);
    $undoSet = ChangeSet::query()->findOrFail($first->undoSetId);

    expect($service->fresh()->name)->toBe('Stara nazwa');

    $second = app(UndoChangeSet::class)->handle($undoSet, $actor);

    expect($second->undone)->toHaveCount(1)
        ->and($second->conflicts)->toBe([])
        ->and($second->refused)->toBe([])
        ->and($recorder->snapshot($service->fresh()))->toEqual($afterOriginal)
        ->and($undoSet->fresh()->undone_at)->not->toBeNull();
});

test('undoing twice reports already undone', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nowa nazwa'], $actor));
    $entry = $set->entries()->sole();

    app(UndoChangeEntry::class)->handle($entry, $actor);
    $second = app(UndoChangeEntry::class)->handle($entry->fresh(), $actor);

    expect($second->undone)->toBe([])
        ->and($second->conflicts)->toBe([])
        ->and($second->refused)->toBe([['entryId' => $entry->id, 'reason' => 'already undone']])
        ->and($second->undoSetId)->toBeNull()
        ->and($service->fresh()->name)->toBe('Stara nazwa')
        ->and(ChangeEntry::query()->count())->toBe(2);
});

test('set undo writes one audit entry without content', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nowa nazwa'], $actor));

    app(UndoChangeSet::class)->handle($set, $actor);

    $logs = AuditLog::query()->where('action', AuditAction::ChangeSetUndone)->get();

    expect($logs)->toHaveCount(1)
        ->and($logs->sole()->subject_type)->toBe($set->getMorphClass())
        ->and($logs->sole()->subject_id)->toBe($set->id)
        ->and($logs->sole()->actor_id)->toBe($actor->id)
        ->and($logs->sole()->changes)->toEqual([
            'undone' => ['old' => null, 'new' => 1],
            'skipped' => ['old' => null, 'new' => 0],
        ]);
});

test('undoing the undo of a created page brings it back live', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoAdmin();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);

    $first = app(UndoChangeSet::class)->handle($set, $actor);
    $undoSet = ChangeSet::query()->findOrFail($first->undoSetId);
    $undoEntry = $undoSet->entries()->sole();

    expect($page->fresh()->trashed())->toBeTrue();

    $second = app(UndoChangeSet::class)->handle($undoSet, $actor);
    $entry = ChangeSet::query()->findOrFail($second->undoSetId)->entries()->sole();

    expect($second->undone)->toBe([$undoEntry->id])
        ->and($second->conflicts)->toBe([])
        ->and($second->refused)->toBe([])
        ->and($page->fresh()->trashed())->toBeFalse()
        ->and($page->translations()->sole()->title)->toBe('Nowa strona')
        ->and($entry->before['_visibility'])->toBe('trashed')
        ->and($entry->after['_visibility'])->toBe('live');
});

test('an entry that cannot be restored is refused and the rest of the set is undone', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $first = undoService('Pierwsza', 'pierwsza');
    $second = undoService('Druga', 'druga');

    $recorder->update($set, $first, fn (): Service => undoUpdateService($first, ['slug' => 'pierwsza-nowa'], $actor));
    $recorder->update($set, $second, fn (): Service => undoUpdateService($second, ['name' => 'Druga nowa'], $actor));
    [$firstEntry, $secondEntry] = $set->entries()->get()->all();

    // The person takes the slug the first step started from.
    app(CreateService::class)->handle([
        'name' => 'Zajeta',
        'description' => 'Opis uslugi',
        'slug' => 'pierwsza',
        'published' => true,
    ], null, $actor);

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([$secondEntry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toHaveCount(1)
        ->and($outcome->refused[0]['entryId'])->toBe($firstEntry->id)
        ->and($outcome->refused[0]['reason'])->not->toBe('')
        ->and($first->fresh()->slug)->toBe('pierwsza-nowa')
        ->and($second->fresh()->name)->toBe('Druga')
        ->and($set->fresh()->undone_at)->toBeNull();
});

test('a created page a person trashed is undone without a conflict', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    app(DeletePage::class)->handle($page->fresh(), $actor);

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($outcome->refused)->toBe([])
        ->and($page->fresh()->trashed())->toBeTrue()
        ->and($entry->fresh()->undone_at)->not->toBeNull()
        ->and(ChangeSet::query()->findOrFail($outcome->undoSetId)->entries()->count())->toBe(0);
});

test('a sub-item edited by a person keeps its parent menu item', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $parent = undoCreateMenuItem($recorder, $set, $actor);
    $child = undoCreateMenuItem($recorder, $set, $actor, parentId: $parent->id);
    [$parentEntry, $childEntry] = $set->entries()->get()->all();

    // The person edits the sub-item the program created.
    app(UpdateMenuItem::class)->handle(
        $child->fresh(),
        $actor,
        new MenuItemInputData($parent->id, MenuItemType::External, null, null, null, 'https://example.com', 'Nowa etykieta', false),
        $child->fresh()->updated_at?->toIso8601String() ?? '',
    );

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([
            ['entryId' => $childEntry->id, 'fields' => ['label']],
            ['entryId' => $parentEntry->id, 'fields' => ['children']],
        ])
        ->and(MenuItem::query()->whereKey($parent->id)->exists())->toBeTrue()
        ->and(MenuItem::query()->whereKey($child->id)->exists())->toBeTrue();
});

test('undo restores only the fields the step changed', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    $entry = $set->entries()->sole();

    // The person edits another field of the record afterwards.
    undoUpdateService($service->fresh(), ['description' => 'Opis człowieka'], $actor);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($service->fresh()->name)->toBe('Stara nazwa')
        ->and($service->fresh()->description)->toBe('Opis człowieka');
});

test('a translation added after the step survives the undo', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    $entry = $set->entries()->sole();

    // The person adds another language of the record afterwards.
    app(UpdateService::class)->handle(
        $service->fresh(),
        [],
        $service->fresh()->updated_at?->toIso8601String() ?? '',
        ['en' => ['name' => 'English name', 'description' => 'English description', 'slug' => 'english-name']],
        $actor,
    );

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($service->fresh()->name)->toBe('Stara nazwa')
        ->and($service->fresh()->translations()->where('locale', 'en')->exists())->toBeTrue();
});

test('a record hidden after the step is not published again by the undo', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    $entry = $set->entries()->sole();

    // The person hides the record afterwards.
    undoUpdateService($service->fresh(), ['published' => false], $actor);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->conflicts)->toBe([])
        ->and($service->fresh()->name)->toBe('Stara nazwa')
        ->and($service->fresh()->published)->toBeFalse();
});

test('a created record a person published blocks the undo until it is forced', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = $recorder->create($set, fn (): Service => app(CreateService::class)->handle([
        'name' => 'Nowa usluga',
        'description' => 'Opis uslugi',
        'slug' => 'nowa-usluga',
        'published' => false,
    ], null, $actor));
    $entry = $set->entries()->sole();

    // The person publishes the draft the program created.
    undoUpdateService($service->fresh(), ['published' => true], $actor);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([['entryId' => $entry->id, 'fields' => ['_visibility']]])
        ->and($service->fresh()->published)->toBeTrue()
        ->and($entry->fresh()->undone_at)->toBeNull();

    $forced = app(UndoChangeEntry::class)->handle($entry, $actor, null, true);

    expect($forced->undone)->toBe([$entry->id])
        ->and($service->fresh()->published)->toBeFalse()
        ->and($service->fresh()->name)->toBe('Nowa usluga');
});

test('a created page with a published translation conflicts on status', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoAdmin();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    // The person publishes the translation of the page the program created.
    $page->translations()
        ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
        ->update(['status' => PublicationStatus::Published->value]);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toBe([['entryId' => $entry->id, 'fields' => ['status']]])
        ->and($page->fresh()->trashed())->toBeFalse()
        ->and($entry->fresh()->undone_at)->toBeNull();
});

test('undo without the delete ability is refused and nothing is trashed', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    expect($outcome->refused)->toBe([['entryId' => $entry->id, 'reason' => 'forbidden']])
        ->and($outcome->undone)->toBe([])
        ->and($page->fresh()->trashed())->toBeFalse()
        ->and($entry->fresh()->undone_at)->toBeNull()
        ->and(ChangeEntry::query()->count())->toBe(1);
});

test('a set undo that undoes nothing leaves no undo set and no audit entry', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $service = undoService();

    $recorder->update($set, $service, fn (): Service => undoUpdateService($service, ['name' => 'Nazwa programu'], $actor));
    undoUpdateService($service->fresh(), ['name' => 'Nazwa człowieka'], $actor);

    $outcome = app(UndoChangeSet::class)->handle($set, $actor);

    expect($outcome->undone)->toBe([])
        ->and($outcome->conflicts)->toHaveCount(1)
        ->and($outcome->undoSetId)->toBeNull()
        ->and($service->fresh()->name)->toBe('Nazwa człowieka')
        ->and(ChangeSet::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', AuditAction::ChangeSetUndone)->count())->toBe(0);
});

test('an undo of a record already at its target writes the audit entry', function () {
    $recorder = app(ChangeRecorder::class);
    $actor = undoActor();
    $set = $recorder->open($actor, ChangeSetSource::Assistant);
    $page = undoCreatePage($recorder, $set, $actor);
    $entry = $set->entries()->sole();

    app(DeletePage::class)->handle($page->fresh(), $actor);

    $outcome = app(UndoChangeEntry::class)->handle($entry, $actor);

    $logs = AuditLog::query()->where('action', AuditAction::ChangeSetUndone)->get();

    expect($outcome->undone)->toBe([$entry->id])
        ->and($outcome->undoSetId)->toBeNull()
        ->and($entry->fresh()->undone_at)->not->toBeNull()
        ->and($logs)->toHaveCount(1)
        ->and($logs->sole()->changes)->toEqual([
            'undone' => ['old' => null, 'new' => 1],
            'skipped' => ['old' => null, 'new' => 0],
        ]);
});
