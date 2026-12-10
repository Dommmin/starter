<?php

use App\Models\Article;
use App\Models\User;

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'modules.comments' => true,
        'modules.newsletter' => true,
    ]);
});

test('admin lists sort by every column offered in the table', function (string $route, string $column) {
    $admin = User::factory()->admin()->create();

    foreach (['asc', 'desc'] as $direction) {
        $this->actingAs($admin)
            ->get(route($route, ['sort' => $column, 'direction' => $direction]))
            ->assertOk()
            ->assertSessionHasNoErrors();
    }
})->with([
    ['admin.articles.index', 'status'],
    ['admin.articles.index', 'published_at'],
    ['admin.pages.index', 'status'],
    ['admin.projects.index', 'name'],
    ['admin.projects.index', 'published'],
    ['admin.services.index', 'name'],
    ['admin.services.index', 'published'],
    ['admin.contact.index', 'name'],
    ['admin.contact.index', 'email'],
    ['admin.contact.index', 'status'],
    ['admin.comments.index', 'status'],
    ['admin.newsletter.index', 'email'],
    ['admin.newsletter.index', 'status'],
    ['admin.faqs.index', 'published'],
    ['admin.media.index', 'status'],
    ['admin.redirects.index', 'is_active'],
]);

test('articles are ordered by the publication date of the listed language', function () {
    $admin = User::factory()->admin()->create();
    $older = Article::factory()->published()->create();
    $newer = Article::factory()->published()->create();
    $older->translations()->update(['published_at' => now()->subDays(5)]);
    $newer->translations()->update(['published_at' => now()->subDay()]);

    $ids = fn (string $direction): array => array_column(
        $this->actingAs($admin)
            ->get(route('admin.articles.index', ['sort' => 'published_at', 'direction' => $direction, 'locale' => 'en']))
            ->assertOk()
            ->inertiaProps('items'),
        'id',
    );

    expect($ids('asc'))->toBe([$older->id, $newer->id])
        ->and($ids('desc'))->toBe([$newer->id, $older->id]);
});
