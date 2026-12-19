<?php

use App\Actions\Content\ApplySnapshot;
use App\Data\Home\HeroContentData;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\AuditLog;
use App\Models\ContentRevision;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A page in the sections layout with a Polish translation and one hero
 * section.
 */
function snapshotPage(): Page
{
    $page = Page::factory()->create(['layout_mode' => 'sections']);
    PageTranslation::factory()->for($page)->locale('pl')->create(['title' => 'Stary tytuł']);
    $page->sections()->create([
        'locale' => 'pl',
        'type' => HomeSectionType::Hero,
        'position' => 1,
        'enabled' => true,
        'content' => new HeroContentData(title: 'Stary bohater'),
    ]);

    return $page->fresh();
}

/**
 * The record types of the change log: how to create one and how to change
 * its content behind the snapshot's back.
 *
 * @return array<string, array{Closure, Closure}>
 */
function snapshotRecords(): array
{
    return [
        'page' => [
            fn (): Page => snapshotPage(),
            function (Page $page): void {
                $page->translations()->update(['title' => 'Nowy tytuł']);
                $page->sections()->delete();
                $page->update(['layout_mode' => 'rich_text']);
            },
        ],
        'article' => [
            function (): Article {
                $article = Article::factory()->create();
                ArticleTranslation::factory()->for($article)->locale('pl')->create(['title' => 'Stary tytuł']);

                return $article->fresh();
            },
            fn (Article $article) => $article->translations()->update(['title' => 'Nowy tytuł', 'excerpt' => 'Nowy zajawka']),
        ],
        'service' => [
            function (): Service {
                $service = Service::factory()->create(['name' => 'Stara nazwa']);
                ServiceTranslation::factory()->for($service)->create(['locale' => 'pl', 'name' => 'Stara nazwa PL']);

                return $service->fresh();
            },
            function (Service $service): void {
                $service->update(['name' => 'Nowa nazwa']);
                $service->translations()->update(['name' => 'Nowa nazwa PL']);
            },
        ],
        'faq' => [
            fn (): Faq => Faq::factory()->create(['question' => 'Stare pytanie?']),
            fn (Faq $faq) => $faq->update(['question' => 'Nowe pytanie?']),
        ],
        'menu item' => [
            fn (): MenuItem => MenuItem::factory()->create(['label' => 'Stara etykieta']),
            fn (MenuItem $item) => $item->update(['label' => 'Nowa etykieta']),
        ],
        'home section' => [
            fn (): HomeSection => HomeSection::factory()->ofType(HomeSectionType::Hero)
                ->create(['content' => new HeroContentData(title: 'Stary bohater')]),
            fn (HomeSection $section) => $section->update(['content' => new HeroContentData(title: 'Nowy bohater')]),
        ],
    ];
}

test('applies a captured snapshot back onto the record', function (Closure $create, Closure $change) {
    $actor = User::factory()->editor()->create();
    $snapshots = app(ContentSnapshots::class);
    $record = $create();
    $before = $snapshots->capture($record);

    $change($record);

    // The ledger adds the visibility of a record to its snapshot; applying
    // one must never change it.
    DB::transaction(fn () => app(ApplySnapshot::class)->handle($record, [...$before, '_visibility' => false], $actor));

    expect($snapshots->capture($record->fresh()))->toEqual($before);
})->with(snapshotRecords());

test('changedFields lists only differing content keys', function () {
    $before = app(ContentSnapshots::class)->capture(snapshotPage());
    $after = $before;
    $after['translations']['pl']['title'] = 'Nowy tytuł';

    expect(ApplySnapshot::changedFields($before, $after))->toBe(['translations.pl.title']);
});

test('changedFields ignores keys that are not content and reports the ledger visibility key', function () {
    $before = app(ContentSnapshots::class)->capture(snapshotPage());

    $after = [
        ...$before,
        'updated_at' => '2026-12-18 12:00:00',
        'position' => 7,
        'created_by' => 3,
        'updated_by' => 4,
        '_visibility' => true,
    ];
    $after['translations']['pl']['title'] = 'Nowy tytuł';
    // The same section with its keys in another order is no change.
    $after['sections'] = array_map(
        fn (array $section): array => array_reverse($section, preserve_keys: true),
        $before['sections'],
    );

    expect(ApplySnapshot::changedFields($before, $after))->toBe(['_visibility', 'translations.pl.title']);
});

test('refuses a snapshot pointing at a missing target and changes nothing', function () {
    $snapshots = app(ContentSnapshots::class);
    $item = MenuItem::factory()->create(['label' => 'Stara etykieta']);

    // The page of this snapshot no longer exists.
    $snapshot = [...$snapshots->capture($item), 'type' => MenuItemType::Page->value, 'page_id' => 999999];

    $item->update(['label' => 'Nowa etykieta']);
    $unchanged = $snapshots->capture($item->fresh());

    expect(fn () => DB::transaction(fn () => app(ApplySnapshot::class)->handle($item, $snapshot, User::factory()->editor()->create())))
        ->toThrow(ValidationException::class);

    expect($snapshots->capture($item->fresh()))->toEqual($unchanged);
});

test('stamps the actor and stores neither a version nor an audit entry', function () {
    $actor = User::factory()->editor()->create();
    $page = snapshotPage();
    $before = app(ContentSnapshots::class)->capture($page);

    $page->translations()->update(['title' => 'Nowy tytuł']);

    DB::transaction(fn () => app(ApplySnapshot::class)->handle($page, $before, $actor));

    expect($page->fresh()->updated_by)->toBe($actor->id)
        ->and(ContentRevision::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('a record without an author column is still stamped with the time', function () {
    $faq = Faq::factory()->create(['question' => 'Stare pytanie?']);
    $before = app(ContentSnapshots::class)->capture($faq);

    $faq->update(['question' => 'Nowe pytanie?']);
    $stale = $faq->fresh()->updated_at;

    DB::transaction(fn () => app(ApplySnapshot::class)->handle($faq, $before, User::factory()->editor()->create()));

    expect($faq->fresh()->question)->toBe('Stare pytanie?')
        ->and($faq->fresh()->updated_at->greaterThanOrEqualTo($stale))->toBeTrue();
});
