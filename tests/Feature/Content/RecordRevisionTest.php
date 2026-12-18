<?php

use App\Actions\Services\UpdateService;
use App\Data\Home\HeroContentData;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Models\AuditLog;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A revision of the current content of the record, stored the way the update
 * actions store it.
 */
function storedRevisionOf($record): ContentRevision
{
    $record = $record->fresh();
    $snapshots = app(ContentSnapshots::class);
    $snapshots->record($record, null);

    return $snapshots->query($record)->latest('id')->firstOrFail();
}

test('shows the diff of a service revision', function () {
    $service = Service::factory()->create(['name' => 'Old name']);
    $revision = storedRevisionOf($service);
    $service->update(['name' => 'New name']);

    $response = $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.records.revisions.show', ['service', $service->id, $revision->id]))
        ->assertOk();

    $fields = collect($response->json('fields'))->keyBy('field');

    expect($fields['name']['lines'])->toBe([
        ['type' => 'removed', 'text' => 'Old name'],
        ['type' => 'added', 'text' => 'New name'],
    ]);
});

test('restore applies the snapshot, keeps published, records current state first and audits content.revision_restored', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create(['name' => 'Old name', 'published' => true]);
    $revision = storedRevisionOf($service);
    $snapshots = app(ContentSnapshots::class);

    $service->update(['name' => 'New name', 'published' => false]);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['service', $service->id, $revision->id]))
        ->assertRedirect();

    expect($service->fresh()->name)->toBe('Old name')
        ->and($service->fresh()->published)->toBeFalse()
        ->and($snapshots->query($service)->count())->toBe(2)
        ->and($snapshots->query($service)->latest('id')->first()?->snapshot['name'])->toBe('New name')
        ->and(AuditLog::query()->where('action', 'content.revision_restored')->count())->toBe(1);
});

test('restore twice returns to the state before the first restore', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create(['name' => 'First']);
    $first = storedRevisionOf($service);
    $snapshots = app(ContentSnapshots::class);

    $service->update(['name' => 'Second']);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['service', $service->id, $first->id]))
        ->assertRedirect();

    expect($service->fresh()->name)->toBe('First');

    $undo = $snapshots->query($service)->latest('id')->firstOrFail();
    expect($undo->snapshot['name'])->toBe('Second');

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['service', $service->id, $undo->id]))
        ->assertRedirect();

    expect($service->fresh()->name)->toBe('Second');
});

test('revision of another record returns 404', function () {
    $service = Service::factory()->create();
    $other = Service::factory()->create();
    $revision = storedRevisionOf($service);

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.records.revisions.show', ['service', $other->id, $revision->id]))
        ->assertNotFound();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.records.revisions.restore', ['service', $other->id, $revision->id]))
        ->assertNotFound();
});

test('unknown type returns 404', function () {
    $service = Service::factory()->create();
    $revision = storedRevisionOf($service);

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.records.revisions.show', ['page', $service->id, $revision->id]))
        ->assertNotFound();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.records.revisions.restore', ['page', $service->id, $revision->id]))
        ->assertNotFound();
});

test('user without update ability gets 403 and nothing changes', function () {
    $service = Service::factory()->create(['name' => 'Old name']);
    $revision = storedRevisionOf($service);
    $snapshots = app(ContentSnapshots::class);
    $service->update(['name' => 'New name']);

    $this->actingAs(User::factory()->viewer()->create())
        ->getJson(route('admin.records.revisions.show', ['service', $service->id, $revision->id]))
        ->assertForbidden();

    $this->actingAs(User::factory()->viewer()->create())
        ->post(route('admin.records.revisions.restore', ['service', $service->id, $revision->id]))
        ->assertForbidden();

    expect($service->fresh()->name)->toBe('New name')
        ->and($snapshots->query($service)->count())->toBe(1)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('restoring the slug of a published service keeps its old address working', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create(['slug' => 'uslugi-a', 'published' => true]);
    $revision = storedRevisionOf($service);

    app(UpdateService::class)->handle(
        $service,
        ['slug' => 'uslugi-b'],
        $service->updated_at->toIso8601String(),
        null,
        $editor,
    );

    expect($service->fresh()->slug)->toBe('uslugi-b');

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['service', $service->id, $revision->id]))
        ->assertRedirect();

    expect($service->fresh()->slug)->toBe('uslugi-a');

    // The redirect of the rename would hide the restored page.
    $this->get(route('services.show', ['slug' => 'uslugi-a']))->assertOk();
    $this->get(route('services.show', ['slug' => 'uslugi-b']))->assertRedirect(route('services.show', ['slug' => 'uslugi-a']));
});

test('restoring over HTTP brings the content back, keeps the state and stores one more version', function (string $type, Closure $make, Closure $change, Closure $restored) {
    $editor = User::factory()->editor()->create();
    $record = $make();
    $revision = storedRevisionOf($record);
    $snapshots = app(ContentSnapshots::class);

    $change($record);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', [$type, $record->id, $revision->id]))
        ->assertRedirect();

    expect($restored($record->fresh()))->toBeTrue()
        ->and($snapshots->query($record)->count())->toBe(2);
})->with([
    'faq' => [
        'faq',
        fn () => Faq::factory()->create(['question' => 'Old question', 'published' => false]),
        fn (Faq $faq) => $faq->update(['question' => 'New question', 'published' => true]),
        fn (Faq $faq) => $faq->question === 'Old question' && $faq->published === true,
    ],
    'home section' => [
        'home-section',
        fn () => HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['enabled' => false]),
        fn (HomeSection $section) => $section->update(['content' => HeroContentData::from(['title' => 'New title']), 'enabled' => true]),
        fn (HomeSection $section) => $section->content->title !== 'New title' && $section->enabled === true,
    ],
    'menu item' => [
        'menu-item',
        fn () => MenuItem::factory()->create(['label' => 'Old label']),
        fn (MenuItem $item) => $item->update(['label' => 'New label']),
        fn (MenuItem $item) => $item->label === 'Old label',
    ],
]);

test('a menu item restore is refused when the page it points to is gone', function () {
    $editor = User::factory()->editor()->create();
    $item = MenuItem::factory()->create(['label' => 'Old label']);
    $snapshots = app(ContentSnapshots::class);

    // The page of this version no longer exists.
    $revision = ContentRevision::query()->create([
        'subject_type' => $item->getMorphClass(),
        'subject_id' => $item->id,
        'author_id' => null,
        'snapshot' => [...$snapshots->capture($item), 'type' => MenuItemType::Page->value, 'page_id' => 999999],
    ]);

    $item->update(['label' => 'New label']);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['menu-item', $item->id, $revision->id]))
        ->assertSessionHasErrors();

    expect($item->fresh()->label)->toBe('New label')
        ->and($item->fresh()->type)->toBe(MenuItemType::External)
        ->and($snapshots->query($item)->count())->toBe(1);
});

test('a menu item restore is refused when its type breaks the menu structure', function () {
    $editor = User::factory()->editor()->create();
    $parent = MenuItem::factory()->create();
    $item = MenuItem::factory()->childOf($parent)->create(['label' => 'Old label']);
    $snapshots = app(ContentSnapshots::class);

    $revision = ContentRevision::query()->create([
        'subject_type' => $item->getMorphClass(),
        'subject_id' => $item->id,
        'author_id' => null,
        'snapshot' => [...$snapshots->capture($item), 'type' => MenuItemType::Group->value],
    ]);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['menu-item', $item->id, $revision->id]))
        ->assertSessionHasErrors();

    expect($item->fresh()->type)->toBe(MenuItemType::External)
        ->and($snapshots->query($item)->count())->toBe(1);
});

test('a service restore is refused when a translation slug is used by another service now', function () {
    $editor = User::factory()->editor()->create();
    $service = Service::factory()->create(['name' => 'Old name']);
    ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'slug' => 'usluga']);
    $revision = storedRevisionOf($service->fresh());
    $snapshots = app(ContentSnapshots::class);

    $service->update(['name' => 'New name']);
    $service->translations()->update(['slug' => 'usluga-2']);
    ServiceTranslation::factory()->for(Service::factory()->create())->create(['locale' => 'pl', 'slug' => 'usluga']);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['service', $service->id, $revision->id]))
        ->assertSessionHasErrors();

    expect($service->translations()->sole()->slug)->toBe('usluga-2')
        ->and($service->fresh()->name)->toBe('New name')
        ->and($snapshots->query($service)->count())->toBe(1);
});

test('a menu item restore is refused when it would move a parent with children to another menu', function () {
    $editor = User::factory()->editor()->create();
    $parent = MenuItem::factory()->create(['label' => 'Old label']);
    MenuItem::factory()->childOf($parent)->create();
    $snapshots = app(ContentSnapshots::class);

    // This version puts the parent in another language; its children stay.
    $revision = ContentRevision::query()->create([
        'subject_type' => $parent->getMorphClass(),
        'subject_id' => $parent->id,
        'author_id' => null,
        'snapshot' => [...$snapshots->capture($parent), 'locale' => 'pl'],
    ]);

    $parent->update(['label' => 'New label']);

    $this->actingAs($editor)->post(route('admin.records.revisions.restore', ['menu-item', $parent->id, $revision->id]))
        ->assertSessionHasErrors();

    expect($parent->fresh()->locale)->toBe(config('localization.public_default', 'en'))
        ->and($parent->fresh()->label)->toBe('New label')
        ->and($snapshots->query($parent)->count())->toBe(1);
});
