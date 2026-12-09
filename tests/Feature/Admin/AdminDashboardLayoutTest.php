<?php

use App\Models\Article;
use App\Models\DashboardPreference;
use App\Models\NotFoundLog;
use App\Models\Tag;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

function layoutOf(array $ids, bool $visible = true): array
{
    return array_map(fn (string $id): array => ['id' => $id, 'visible' => $visible, 'range' => null], $ids);
}

test('the default layout offers every widget, with the newer ones hidden', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.layout.0', ['id' => 'attention', 'visible' => true, 'range' => null, 'ranges' => []])
            ->where('overview.layout.2', ['id' => 'messages_chart', 'visible' => true, 'range' => 30, 'ranges' => [30, 7, 90]])
            ->where('overview.layout.3.visible', false)
            ->where('overview.publishingChart', null)
            ->where('overview.topTags', null)
            ->where('overview.notFound', null));
});

test('a saved layout keeps order, visibility and range for its owner only', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();

    $this->actingAs($admin)->put(route('admin.dashboard.layout.update'), ['layout' => [
        ['id' => 'activity', 'visible' => true, 'range' => null],
        ['id' => 'messages_chart', 'visible' => false, 'range' => 7],
    ]])->assertRedirect();

    $this->actingAs($admin)->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.layout.0.id', 'activity')
            ->where('overview.layout.1', ['id' => 'messages_chart', 'visible' => false, 'range' => 7, 'ranges' => [30, 7, 90]])
            ->where('overview.layout.2.id', 'attention')
            ->has('overview.contact.daily', 7));

    $this->actingAs($other)->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page->where('overview.layout.0.id', 'attention'));
});

test('the new widgets bring their data once shown', function () {
    $tag = Tag::factory()->create();
    $article = Article::factory()->published()->create();
    $article->tags()->attach($tag);
    NotFoundLog::query()->create(['path' => '/gone', 'hits' => 4, 'last_seen_at' => now()]);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->put(route('admin.dashboard.layout.update'), ['layout' => [
        ['id' => 'publishing_chart', 'visible' => true, 'range' => 7],
        ['id' => 'top_tags', 'visible' => true],
        ['id' => 'not_found', 'visible' => true],
    ]])->assertRedirect();

    $this->actingAs($admin)->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.publishingChart', 7)
            ->where('overview.topTags.0.count', 1)
            ->where('overview.notFound.0', ['path' => '/gone', 'hits' => 4]));
});

test('widgets a user may not open are neither offered nor stored', function () {
    $viewer = User::factory()->viewer()->create();

    $this->actingAs($viewer)->put(route('admin.dashboard.layout.update'), ['layout' => layoutOf(['activity', 'attention'])])
        ->assertRedirect();

    expect(DashboardPreference::query()->whereBelongsTo($viewer)->first()?->layout)->toHaveCount(1);

    $this->actingAs($viewer)->get(route('admin.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.layout', fn ($layout) => collect($layout)->pluck('id')->doesntContain('activity')));
});

test('an invalid layout is rejected and changes nothing', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->put(route('admin.dashboard.layout.update'), ['layout' => [
        ['id' => 'nope', 'visible' => true],
    ]])->assertSessionHasErrors('layout.0.id');

    $this->actingAs($admin)->put(route('admin.dashboard.layout.update'), ['layout' => [
        ['id' => 'messages_chart', 'visible' => true, 'range' => 5],
    ]])->assertSessionHasErrors('layout.0.range');

    expect(DashboardPreference::query()->count())->toBe(0);
});

test('resetting restores the default layout', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->put(route('admin.dashboard.layout.update'), ['layout' => layoutOf(['activity'], false)]);

    $this->actingAs($admin)->delete(route('admin.dashboard.layout.destroy'))->assertRedirect();

    expect(DashboardPreference::query()->count())->toBe(0);
});

test('guests cannot change a layout', function () {
    $this->put(route('admin.dashboard.layout.update'), ['layout' => layoutOf(['attention'])])
        ->assertRedirect(route('login'));
});
