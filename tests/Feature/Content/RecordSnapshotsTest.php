<?php

use App\Actions\Faqs\UpdateFaq;
use App\Actions\Home\UpdateHomeSection;
use App\Actions\Navigation\UpdateMenuItem;
use App\Actions\Services\UpdateService;
use App\Data\Home\HeroContentData;
use App\Data\Navigation\MenuItemInputData;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * The record types that keep revisions: how to create one, how to change one
 * content field through its update action, where that field lives in a
 * snapshot, and the value it starts with.
 *
 * @return array<string, array{Closure, Closure, Closure, string}>
 */
function revisionRecords(): array
{
    return [
        'service' => [
            fn (): Service => Service::factory()->create(['name' => 'Old name']),
            fn (Service $record, User $actor, string $value, string $expectedUpdatedAt): Service => app(UpdateService::class)
                ->handle($record, ['name' => $value], $expectedUpdatedAt, null, $actor),
            fn (array $snapshot): mixed => $snapshot['name'],
            'Old name',
        ],
        'faq' => [
            fn (): Faq => Faq::factory()->create(['question' => 'Old question?']),
            fn (Faq $record, User $actor, string $value, string $expectedUpdatedAt): Faq => app(UpdateFaq::class)
                ->handle($record, ['question' => $value], $expectedUpdatedAt, $actor),
            fn (array $snapshot): mixed => $snapshot['question'],
            'Old question?',
        ],
        'menu item' => [
            fn (): MenuItem => MenuItem::factory()->create(['label' => 'Old label']),
            fn (MenuItem $record, User $actor, string $value, string $expectedUpdatedAt): MenuItem => app(UpdateMenuItem::class)
                ->handle($record, $actor, new MenuItemInputData(
                    parentId: null,
                    type: MenuItemType::External,
                    pageId: null,
                    articleId: null,
                    anchor: null,
                    url: $record->url,
                    label: $value,
                    openInNewTab: false,
                ), $expectedUpdatedAt),
            fn (array $snapshot): mixed => $snapshot['label'],
            'Old label',
        ],
        'home section' => [
            fn (): HomeSection => HomeSection::factory()->ofType(HomeSectionType::Hero)
                ->create(['content' => new HeroContentData(title: 'Old hero title')]),
            fn (HomeSection $record, User $actor, string $value, string $expectedUpdatedAt): HomeSection => app(UpdateHomeSection::class)
                ->handle($record, $actor, new HeroContentData(title: $value), $expectedUpdatedAt),
            fn (array $snapshot): mixed => $snapshot['content']['title'],
            'Old hero title',
        ],
    ];
}

test('an update records the previous content as a revision', function (Closure $create, Closure $update, Closure $read, string $previous) {
    $editor = User::factory()->editor()->create();
    $record = $create();

    $update($record, $editor, 'New value', $record->updated_at?->toIso8601String());

    $revision = ContentRevision::query()->sole();

    expect($revision->author_id)->toBe($editor->id)
        ->and($revision->subject_type)->toBe($record->getMorphClass())
        ->and($revision->subject_id)->toBe($record->id)
        ->and($read($revision->snapshot))->toBe($previous);
})->with(revisionRecords());

test('saving without changes adds no revision', function (Closure $create, Closure $update, Closure $read, string $previous) {
    $editor = User::factory()->editor()->create();
    $record = $create();

    $update($record, $editor, 'New value', $record->updated_at?->toIso8601String());
    $unchanged = $record->fresh();
    $update($unchanged, $editor, 'New value', $unchanged->updated_at?->toIso8601String());

    expect(ContentRevision::query()->count())->toBe(1);
})->with(revisionRecords());

test('keeps at most KEEP revisions', function (Closure $create, Closure $update, Closure $read, string $previous) {
    $editor = User::factory()->editor()->create();
    $record = $create();
    $snapshots = app(ContentSnapshots::class);

    foreach (range(1, ContentSnapshots::KEEP + 3) as $number) {
        $current = $record->fresh();
        $update($current, $editor, "Version {$number}", $current->updated_at?->toIso8601String());
    }

    expect($snapshots->query($record)->count())->toBe(ContentSnapshots::KEEP)
        ->and(ContentRevision::query()->count())->toBe(ContentSnapshots::KEEP);
})->with(revisionRecords());

test('a conflict on updated_at stores no revision', function (Closure $create, Closure $update, Closure $read, string $previous) {
    $editor = User::factory()->editor()->create();
    $record = $create();

    expect(fn () => $update($record, $editor, 'New value', $record->updated_at?->subMinute()->toIso8601String()))
        ->toThrow(ValidationException::class);

    expect(ContentRevision::query()->count())->toBe(0);
})->with(revisionRecords());

test('deleting the record forgets its revisions', function (string $route, Closure $create) {
    $admin = User::factory()->admin()->create();
    $record = $create();
    app(ContentSnapshots::class)->record($record, null);

    expect(ContentRevision::query()->count())->toBe(1);

    $this->actingAs($admin)->delete(route($route, $record))->assertRedirect();

    expect(ContentRevision::query()->count())->toBe(0);
})->with([
    'service' => ['admin.services.destroy', fn (): Service => Service::factory()->create()],
    'faq' => ['admin.faqs.destroy', fn (): Faq => Faq::factory()->create()],
    'menu item' => ['admin.navigation.destroy', fn (): MenuItem => MenuItem::factory()->create()],
]);

test('deleting many services forgets the revisions of each of them', function () {
    $admin = User::factory()->admin()->create();
    [$first, $second, $kept] = Service::factory()->count(3)->create();
    $snapshots = app(ContentSnapshots::class);

    foreach ([$first, $second, $kept] as $service) {
        $snapshots->record($service, null);
    }

    $this->actingAs($admin)
        ->from(route('admin.services.index'))
        ->delete(route('admin.services.destroy-many'), ['ids' => [$first->id, $second->id]])
        ->assertRedirect(route('admin.services.index'));

    expect($snapshots->query($first)->count())->toBe(0)
        ->and($snapshots->query($second)->count())->toBe(0)
        ->and($snapshots->query($kept)->count())->toBe(1);
});

test('a snapshot holds the content fields only', function (Closure $create, array $keys) {
    $record = $create();

    expect(array_keys(app(ContentSnapshots::class)->capture($record)))->toBe($keys);
})->with([
    'service' => [
        fn (): Service => Service::factory()->create(),
        ['name', 'description', 'body', 'cover_media_id', 'slug', 'seo_title', 'seo_description', 'noindex', 'og_image_media_id', 'translations'],
    ],
    'faq' => [
        fn (): Faq => Faq::factory()->create(),
        ['question', 'answer', 'locale'],
    ],
    'menu item' => [
        fn (): MenuItem => MenuItem::factory()->create(),
        ['location', 'locale', 'type', 'page_id', 'article_id', 'anchor', 'url', 'label', 'open_in_new_tab'],
    ],
    'home section' => [
        fn (): HomeSection => HomeSection::factory()->ofType(HomeSectionType::Hero)->create(),
        ['locale', 'type', 'content'],
    ],
]);

test('a service snapshot keeps the content of its translations', function () {
    $service = Service::factory()->create();
    $translation = ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'name' => 'Stara nazwa'])->fresh();

    $snapshot = app(ContentSnapshots::class)->capture($service->fresh());

    expect($snapshot['translations'])->toBe(['pl' => [
        'name' => 'Stara nazwa',
        'description' => $translation->description,
        'body' => $translation->body,
        'slug' => $translation->slug,
        'seo_title' => $translation->seo_title,
        'seo_description' => $translation->seo_description,
        'noindex' => $translation->noindex,
    ]]);
});

test('applying a snapshot brings the changed content back', function (Closure $create, Closure $change, Closure $read) {
    $record = $create()->fresh();
    $snapshot = app(ContentSnapshots::class)->capture($record);

    $change($record);
    $record->applyContentSnapshot($snapshot);
    $record->save();

    expect($read(app(ContentSnapshots::class)->capture($record->fresh())))->toBe($read($snapshot));
})->with([
    'service' => [
        fn (): Service => Service::factory()->create(['name' => 'Old name']),
        fn (Service $record) => $record->update(['name' => 'New name']),
        fn (array $snapshot): mixed => $snapshot['name'],
    ],
    'faq' => [
        fn (): Faq => Faq::factory()->create(['question' => 'Old question?']),
        fn (Faq $record) => $record->update(['question' => 'New question?']),
        fn (array $snapshot): mixed => $snapshot['question'],
    ],
    'menu item' => [
        fn (): MenuItem => MenuItem::factory()->create(['label' => 'Old label']),
        fn (MenuItem $record) => $record->update(['label' => 'New label']),
        fn (array $snapshot): mixed => $snapshot['label'],
    ],
    'home section' => [
        fn (): HomeSection => HomeSection::factory()->ofType(HomeSectionType::Hero)
            ->create(['content' => new HeroContentData(title: 'Old hero title')]),
        fn (HomeSection $record) => $record->update(['content' => new HeroContentData(title: 'New hero title')]),
        fn (array $snapshot): mixed => $snapshot['content']['title'],
    ],
]);

test('applying a service snapshot restores its translations and keeps the publication state', function () {
    $service = Service::factory()->create(['name' => 'Old name', 'published' => true])->fresh();
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'name' => 'Stara nazwa']);
    $snapshot = app(ContentSnapshots::class)->capture($service->fresh());

    $service->update(['name' => 'New name', 'published' => false]);
    $service->translations()->update(['name' => 'Nowa nazwa']);

    $service->applyContentSnapshot($snapshot);
    $service->save();

    expect($service->fresh()->name)->toBe('Old name')
        ->and($service->fresh()->published)->toBeFalse()
        ->and($service->translations()->sole()->name)->toBe('Stara nazwa');
});

test('applying a menu item snapshot keeps its parent and position', function () {
    $parent = MenuItem::factory()->create();
    $item = MenuItem::factory()->childOf($parent)->create(['label' => 'Old label'])->fresh();
    $snapshot = app(ContentSnapshots::class)->capture($item);

    $item->update(['label' => 'New label', 'position' => 9]);
    $item->applyContentSnapshot([...$snapshot, 'parent_id' => null, 'position' => 1]);
    $item->save();

    expect($item->fresh()->label)->toBe('Old label')
        ->and($item->fresh()->parent_id)->toBe($parent->id)
        ->and($item->fresh()->position)->toBe(9);
});
