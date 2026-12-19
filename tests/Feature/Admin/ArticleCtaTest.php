<?php

use App\Models\ArticleCta;
use App\Models\AuditLog;
use App\Models\LeadMagnet;
use App\Models\Tag;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ctaPayload(array $overrides = []): array
{
    return [
        'content' => [
            'en' => ['title' => 'Need help?', 'text' => 'We build it.', 'button_label' => 'Contact us', 'url' => '/contact'],
            'pl' => ['title' => '', 'text' => '', 'button_label' => '', 'url' => ''],
        ],
        'tag_ids' => [],
        'enabled' => true,
        'is_default' => false,
        'sort_order' => 0,
        ...$overrides,
    ];
}

test('an editor creates and updates a box with its tags', function () {
    $tag = Tag::factory()->create();
    $this->actingAs(User::factory()->editor()->create());

    $this->post(route('admin.article-ctas.store'), ctaPayload(['tag_ids' => [$tag->id]]))->assertSessionHasNoErrors()->assertRedirect();

    $cta = ArticleCta::query()->sole();
    expect(array_keys($cta->content))->toBe(['en'])
        ->and($cta->tags->modelKeys())->toBe([$tag->id]);

    $this->put(route('admin.article-ctas.update', $cta), ctaPayload([
        'updated_at' => $cta->updated_at->toIso8601String(),
        'enabled' => false,
    ]))->assertSessionHasNoErrors();

    expect($cta->fresh()->enabled)->toBeFalse()
        ->and($cta->fresh()->tags()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'article_cta.updated')->count())->toBe(1);
});

test('unsafe addresses are rejected', function (string $url) {
    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-ctas.store'), ctaPayload([
            'content' => ['en' => ['title' => 'T', 'text' => 'X', 'button_label' => 'B', 'url' => $url]],
        ]))->assertSessionHasErrors('content.en.url');

    expect(ArticleCta::query()->count())->toBe(0);
})->with(['javascript:alert(1)', '//evil.example', '/\\evil.example', 'data:text/html,x', 'contact', 'https://a b']);

test('the default language is required and another is all or nothing', function () {
    $this->actingAs(User::factory()->editor()->create());

    $this->post(route('admin.article-ctas.store'), ctaPayload(['content' => ['en' => ['title' => 'Only a title']]]))
        ->assertSessionHasErrors(['content.en.text', 'content.en.button_label', 'content.en.url']);

    $this->post(route('admin.article-ctas.store'), ctaPayload(['content' => [
        'en' => ['title' => 'T', 'text' => 'X', 'button_label' => 'B', 'url' => 'https://example.com'],
        'pl' => ['title' => 'Tylko tytuł'],
    ]]))->assertSessionHasErrors(['content.pl.text', 'content.pl.button_label', 'content.pl.url']);

    expect(ArticleCta::query()->count())->toBe(0);
});

test('only one box stays the default', function () {
    $first = ArticleCta::factory()->default()->create();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-ctas.store'), ctaPayload(['is_default' => true]))->assertSessionHasNoErrors();

    expect(ArticleCta::query()->where('is_default', true)->count())->toBe(1)
        ->and($first->fresh()->is_default)->toBeFalse();
});

test('a viewer lists boxes, changes nothing, and only an administrator deletes', function () {
    $cta = ArticleCta::factory()->create();
    $cta->tags()->attach(Tag::factory()->create());
    $this->actingAs(User::factory()->viewer()->create());

    $this->get(route('admin.article-ctas.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/article-ctas/index')->where('canCreate', false));
    $this->post(route('admin.article-ctas.store'), ctaPayload())->assertForbidden();
    $this->put(route('admin.article-ctas.update', $cta), ctaPayload())->assertForbidden();
    $this->actingAs(User::factory()->editor()->create())->delete(route('admin.article-ctas.destroy', $cta))->assertForbidden();

    expect(ArticleCta::query()->count())->toBe(1);

    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('admin.article-ctas.destroy', $cta))->assertRedirect(route('admin.article-ctas.index'));

    expect(ArticleCta::query()->count())->toBe(0)
        ->and(Tag::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'article_cta.deleted')->exists())->toBeTrue();
});

test('the editor still opens after one of its tags is deleted', function () {
    $tag = Tag::factory()->create();
    $cta = ArticleCta::factory()->create();
    $cta->tags()->attach($tag);
    $tag->delete();

    $this->actingAs(User::factory()->editor()->create())
        ->get(route('admin.article-ctas.edit', $cta))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cta.tagIds', []));
});

test('the text of a box may span several lines but the title may not', function () {
    $this->actingAs(User::factory()->editor()->create());
    $content = ['title' => 'Title', 'text' => "First line\r\n\r\nSecond line", 'button_label' => 'Go', 'url' => '/go'];

    $this->post(route('admin.article-ctas.store'), ctaPayload(['content' => ['en' => $content]]))->assertSessionHasNoErrors();

    expect(ArticleCta::query()->sole()->content['en']['text'])->toContain("First line\r\n\r\nSecond line");

    $this->post(route('admin.article-ctas.store'), ctaPayload(['content' => ['en' => [...$content, 'title' => "Two\nlines"]]]))
        ->assertSessionHasErrors('content.en.title');
});

test('a switched off box does not take the default from the one readers see', function () {
    $shown = ArticleCta::factory()->default()->create();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-ctas.store'), ctaPayload(['is_default' => true, 'enabled' => false]))
        ->assertSessionHasNoErrors();

    expect($shown->fresh()->is_default)->toBeTrue();
});

test('a box may offer a material instead of a link', function () {
    config(['modules.newsletter' => true, 'modules.lead_magnets' => true]);
    $magnet = LeadMagnet::factory()->create();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-ctas.store'), ctaPayload([
            'content' => ['en' => ['title' => 'Get the checklist', 'text' => 'Sign up and download it.']],
            'lead_magnet_id' => $magnet->id,
        ]))->assertSessionHasNoErrors();

    $cta = ArticleCta::query()->sole();
    expect($cta->lead_magnet_id)->toBe($magnet->id)
        ->and($cta->content['en']['url'] ?? '')->toBe('');

    $this->put(route('admin.article-ctas.update', $cta), ctaPayload([
        'updated_at' => $cta->updated_at->toIso8601String(),
        'content' => ['en' => ['title' => 'Get the checklist', 'text' => 'Sign up and download it.']],
        'lead_magnet_id' => null,
    ]))->assertSessionHasErrors(['content.en.button_label', 'content.en.url']);
});

test('a material box needs an enabled material', function () {
    config(['modules.newsletter' => true, 'modules.lead_magnets' => true]);
    $magnet = LeadMagnet::factory()->disabled()->create();

    $this->actingAs(User::factory()->editor()->create())
        ->post(route('admin.article-ctas.store'), ctaPayload([
            'content' => ['en' => ['title' => 'T', 'text' => 'X']],
            'lead_magnet_id' => $magnet->id,
        ]))->assertSessionHasErrors('lead_magnet_id');

    expect(ArticleCta::query()->count())->toBe(0);
});
