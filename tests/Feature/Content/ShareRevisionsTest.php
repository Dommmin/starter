<?php

use App\Enums\HomeSectionType;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A revision of the current content of the record, stored the way the update
 * actions store it.
 */
function sharedRevisionOf($record): ContentRevision
{
    $snapshots = app(ContentSnapshots::class);
    $snapshots->record($record->fresh(), null);

    return $snapshots->query($record)->latest('id')->firstOrFail();
}

test('the service editor shares the audit history and the revisions with their addresses', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $revision = sharedRevisionOf($service);

    $this->actingAs($admin)->get(route('admin.services.edit', $service))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('recordHistory.entries')
            ->has('revisions', 1)
            ->where('revisions.0.id', $revision->id)
            ->where('revisions.0.showUrl', route('admin.records.revisions.show', ['service', $service->id, $revision->id]))
            ->where('revisions.0.restoreUrl', route('admin.records.revisions.restore', ['service', $service->id, $revision->id]))
        );
});

test('the faq editor shares the audit history and the revisions with their addresses', function () {
    $admin = User::factory()->admin()->create();
    $faq = Faq::factory()->create();
    $revision = sharedRevisionOf($faq);

    $this->actingAs($admin)->get(route('admin.faqs.edit', $faq))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('recordHistory.entries')
            ->has('revisions', 1)
            ->where('revisions.0.id', $revision->id)
            ->where('revisions.0.showUrl', route('admin.records.revisions.show', ['faq', $faq->id, $revision->id]))
            ->where('revisions.0.restoreUrl', route('admin.records.revisions.restore', ['faq', $faq->id, $revision->id]))
        );
});

test('every versioned record shares the revisions with the addresses of its own type', function (string $editRoute, Closure $record, Closure $showUrl, Closure $restoreUrl) {
    $editor = User::factory()->editor()->create();
    $record = $record();
    $revision = sharedRevisionOf($record);

    $this->actingAs($editor)->get(route($editRoute, $record))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('revisions', 1)
            ->where('revisions.0.id', $revision->id)
            ->where('revisions.0.showUrl', $showUrl($record, $revision))
            ->where('revisions.0.restoreUrl', $restoreUrl($record, $revision))
        );
})->with([
    'service' => [
        'admin.services.edit',
        fn () => Service::factory()->create(),
        fn ($record, $revision) => route('admin.records.revisions.show', ['service', $record->id, $revision->id]),
        fn ($record, $revision) => route('admin.records.revisions.restore', ['service', $record->id, $revision->id]),
    ],
    'faq' => [
        'admin.faqs.edit',
        fn () => Faq::factory()->create(),
        fn ($record, $revision) => route('admin.records.revisions.show', ['faq', $record->id, $revision->id]),
        fn ($record, $revision) => route('admin.records.revisions.restore', ['faq', $record->id, $revision->id]),
    ],
    'menu item' => [
        'admin.navigation.edit',
        fn () => MenuItem::factory()->create(),
        fn ($record, $revision) => route('admin.records.revisions.show', ['menu-item', $record->id, $revision->id]),
        fn ($record, $revision) => route('admin.records.revisions.restore', ['menu-item', $record->id, $revision->id]),
    ],
    'home section' => [
        'admin.home-sections.edit',
        fn () => HomeSection::factory()->ofType(HomeSectionType::Hero)->create(),
        fn ($record, $revision) => route('admin.records.revisions.show', ['home-section', $record->id, $revision->id]),
        fn ($record, $revision) => route('admin.records.revisions.restore', ['home-section', $record->id, $revision->id]),
    ],
    'page' => [
        'admin.pages.edit',
        fn () => Page::factory()->create(),
        fn ($record, $revision) => route('admin.pages.revisions.show', [$record, $revision->id]),
        fn ($record, $revision) => route('admin.pages.revisions.restore', [$record, $revision->id]),
    ],
    'article' => [
        'admin.articles.edit',
        fn () => Article::factory()->create(),
        fn ($record, $revision) => route('admin.articles.revisions.show', [$record, $revision->id]),
        fn ($record, $revision) => route('admin.articles.revisions.restore', [$record, $revision->id]),
    ],
]);

test('a user who may not read the audit log gets the revisions without the history', function (string $editRoute, Closure $record) {
    $editor = User::factory()->editor()->create();
    $record = $record();
    sharedRevisionOf($record);

    $this->actingAs($editor)->get(route($editRoute, $record))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('revisions', 1)
            ->missing('recordHistory')
        );
})->with([
    'service' => ['admin.services.edit', fn () => Service::factory()->create()],
    'faq' => ['admin.faqs.edit', fn () => Faq::factory()->create()],
]);

test('a user who may not change the record gets neither the history nor the revisions', function () {
    $viewer = User::factory()->viewer()->create();
    $faq = Faq::factory()->create();
    sharedRevisionOf($faq);

    $this->actingAs($viewer)->get(route('admin.faqs.edit', $faq))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('recordHistory')
            ->missing('revisions')
        );
});
