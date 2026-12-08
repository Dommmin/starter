<?php

use App\Models\Article;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Services\Content\LineDiff;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/** @return array{0: Article, 1: int} The article and the id of a revision of its first state. */
function articleWithRevision(array $before, array $after): array
{
    $article = Article::factory()->create();
    $translation = $article->translations()->first() ?? $article->translations()->create([
        'locale' => 'en', 'title' => 'Title', 'slug' => 'title',
    ]);
    $translation->update($before);

    app(ContentSnapshots::class)->record($article, null);
    $revision = app(ContentSnapshots::class)->query($article)->latest('id')->firstOrFail();

    $translation->update($after);

    return [$article->refresh(), $revision->id];
}

test('the changes of a revision list removed and added lines', function () {
    [$article, $revision] = articleWithRevision(
        ['title' => 'Old title', 'body_markdown' => "Intro\n\nOld paragraph\n\nEnd"],
        ['title' => 'New title', 'body_markdown' => "Intro\n\nNew paragraph\n\nEnd"],
    );

    $response = $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.articles.revisions.show', [$article, $revision]))
        ->assertOk();

    $fields = collect($response->json('fields'))->keyBy('field');

    expect($fields['title']['lines'])->toBe([
        ['type' => 'removed', 'text' => 'Old title'],
        ['type' => 'added', 'text' => 'New title'],
    ])
        ->and($fields['body']['lines'])->toContain(
            ['type' => 'removed', 'text' => 'Old paragraph'],
            ['type' => 'added', 'text' => 'New paragraph'],
        )
        ->and($fields->keys()->all())->toBe(['title', 'body']);
});

test('a change of formatting alone says so instead of listing lines', function () {
    $paragraph = fn (array $marks) => [
        'type' => 'doc',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Same words', ...$marks]]]],
    ];

    [$article, $revision] = articleWithRevision(
        ['body' => $paragraph([]), 'body_markdown' => null],
        ['body' => $paragraph(['marks' => [['type' => 'bold']]]), 'body_markdown' => null],
    );

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.articles.revisions.show', [$article, $revision]))
        ->assertOk()
        ->assertJsonPath('fields.0.field', 'body')
        ->assertJsonPath('fields.0.lines', []);
});

test('an unchanged record has no differences', function () {
    [$article, $revision] = articleWithRevision([], []);

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.articles.revisions.show', [$article, $revision]))
        ->assertOk()
        ->assertExactJson(['fields' => []]);
});

test('a user who may not edit content cannot read a revision', function () {
    [$article, $revision] = articleWithRevision(['title' => 'Secret draft'], ['title' => 'Published']);

    $this->actingAs(User::factory()->viewer()->create())
        ->getJson(route('admin.articles.revisions.show', [$article, $revision]))
        ->assertForbidden()
        ->assertDontSee('Secret draft');
});

test('a revision of another record is not found', function () {
    [, $revision] = articleWithRevision(['title' => 'A'], ['title' => 'B']);

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.articles.revisions.show', [Article::factory()->create(), $revision]))
        ->assertNotFound();

    $this->actingAs(User::factory()->editor()->create())
        ->getJson(route('admin.pages.revisions.show', [Page::factory()->create(), $revision]))
        ->assertNotFound();
});

test('a removed page section shows as removed lines under its language', function () {
    $editor = User::factory()->editor()->create();
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->locale('en')->create();

    $this->actingAs($editor)->post(route('admin.pages.sections.store', $page), ['locale' => 'en', 'type' => 'hero']);
    $this->actingAs($editor)->delete(route('admin.pages.sections.destroy', [$page, $page->sections()->sole()]));

    $withSection = app(ContentSnapshots::class)->query($page)->latest('id')->firstOrFail();

    $fields = collect($this->actingAs($editor)
        ->getJson(route('admin.pages.revisions.show', [$page, $withSection->id]))
        ->assertOk()
        ->json('fields'))->keyBy('field');

    expect($fields['sections']['locale'])->toBe('en')
        ->and($fields['sections']['lines'][0])->toBe([
            'type' => 'removed',
            'text' => '— '.__('admin.homeSections.types.hero'),
        ]);
});

test('unchanged lines far from a change are skipped', function () {
    $old = ['a', 'b', 'c', 'd', 'e', 'f', 'g'];
    $new = ['a', 'b', 'c', 'd', 'e', 'f', 'changed'];

    expect((new LineDiff)->compare($old, $new))->toBe([
        ['type' => 'skipped', 'text' => ''],
        ['type' => 'same', 'text' => 'e'],
        ['type' => 'same', 'text' => 'f'],
        ['type' => 'removed', 'text' => 'g'],
        ['type' => 'added', 'text' => 'changed'],
    ]);
});
