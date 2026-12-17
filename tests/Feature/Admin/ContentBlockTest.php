<?php

use App\Actions\Home\EnsureHomeSections;
use App\Data\Home\HeroContentData;
use App\Enums\HeroVariant;
use App\Enums\HomeSectionType;
use App\Models\ContentBlock;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\User;

beforeEach(function () {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * @return array{Page, PageSection}
 */
function pageWithCta(): array
{
    $page = Page::factory()->create();
    PageTranslation::factory()->for($page)->locale('en')->create();
    $section = $page->sections()->create([
        'locale' => 'en', 'type' => HomeSectionType::Cta, 'position' => 1, 'enabled' => true,
        'content' => EnsureHomeSections::placeholder(HomeSectionType::Cta, 'en'),
    ]);

    return [$page, $section];
}

test('editing a shared section changes every page that uses the block and keeps their history', function () {
    $editor = User::factory()->editor()->create();
    [$first, $section] = pageWithCta();
    [$second] = pageWithCta();

    $this->actingAs($editor)->post(route('admin.pages.sections.share', [$first, $section]), ['name' => 'Main CTA']);
    $block = ContentBlock::query()->sole();
    $this->actingAs($editor)->post(route('admin.pages.blocks.insert', $second), ['content_block_id' => $block->id]);
    ContentRevision::query()->delete();

    $content = [...$section->refresh()->content->toArray(), 'title' => 'New shared title'];
    $this->actingAs($editor)->put(route('admin.pages.sections.update', [$first, $section]), [
        'updated_at' => $section->updated_at?->toIso8601String(),
        'content' => $content,
    ])->assertSessionHasNoErrors();

    $linked = PageSection::query()->where('content_block_id', $block->id)->get();
    expect($linked)->toHaveCount(2)
        ->and($linked->map(fn (PageSection $item): mixed => $item->content->toArray()['title'])->unique()->all())->toBe(['New shared title'])
        ->and($block->refresh()->content->toArray()['title'])->toBe('New shared title')
        ->and(ContentRevision::query()->pluck('subject_id')->sort()->values()->all())->toBe([$first->id, $second->id]);
});

test('a detached section stops following the block', function () {
    $editor = User::factory()->editor()->create();
    [$page, $section] = pageWithCta();
    $this->actingAs($editor)->post(route('admin.pages.sections.share', [$page, $section]), ['name' => 'CTA']);

    $this->actingAs($editor)->post(route('admin.pages.sections.detach', [$page, $section]));

    expect($section->refresh()->content_block_id)->toBeNull();
});

test('the hero layout belongs to a single placement of the shared block', function () {
    $editor = User::factory()->editor()->create();
    [$first] = pageWithCta();
    [$second] = pageWithCta();
    $hero = $first->sections()->create([
        'locale' => 'en', 'type' => HomeSectionType::Hero, 'position' => 2, 'enabled' => true,
        'content' => new HeroContentData(title: 'Opening', variant: HeroVariant::Portrait),
    ]);

    $this->actingAs($editor)
        ->post(route('admin.pages.sections.share', [$first, $hero]), ['name' => 'Opening'])
        ->assertSessionHasNoErrors();
    $block = ContentBlock::query()->sole();
    $this->post(route('admin.pages.blocks.insert', $second), ['content_block_id' => $block->id])
        ->assertSessionHasNoErrors();
    $otherHero = $second->sections()->where('content_block_id', $block->id)->sole();

    expect($otherHero->content->toArray()['variant'])->toBeNull();

    $this->put(route('admin.pages.sections.update', [$second, $otherHero]), [
        'updated_at' => $otherHero->updated_at?->toIso8601String(),
        'content' => [...$otherHero->content->toArray(), 'title' => 'New shared title', 'variant' => 'overlay'],
    ])->assertSessionHasNoErrors();

    expect($hero->refresh()->content->toArray())
        ->toMatchArray(['variant' => 'portrait', 'title' => 'New shared title']);
    expect($otherHero->refresh()->content->toArray())
        ->toMatchArray(['variant' => 'overlay', 'title' => 'New shared title']);
    expect($block->refresh()->content->toArray())
        ->toMatchArray(['variant' => null, 'title' => 'New shared title']);

    $this->delete(route('admin.pages.sections.destroy', [$first, $hero]))->assertSessionHasNoErrors();
    $revision = ContentRevision::query()->where('subject_id', $first->id)->latest('id')->firstOrFail();
    $this->post(route('admin.pages.revisions.restore', [$first, $revision->id]))->assertSessionHasNoErrors();

    expect($first->sections()->where('content_block_id', $block->id)->sole()->content->toArray()['variant'])
        ->toBe('portrait');
});

test('a block in use cannot be deleted', function () {
    $editor = User::factory()->editor()->create();
    [$page, $section] = pageWithCta();
    $this->actingAs($editor)->post(route('admin.pages.sections.share', [$page, $section]), ['name' => 'CTA']);
    $block = ContentBlock::query()->sole();

    $this->actingAs($editor)->delete(route('admin.pages.blocks.destroy', [$page, $block]))->assertSessionHasErrors('block');
    expect(ContentBlock::query()->count())->toBe(1);

    $section->refresh()->forceFill(['content_block_id' => null])->save();
    $this->actingAs($editor)->delete(route('admin.pages.blocks.destroy', [$page, $block]))->assertSessionHasNoErrors();
    expect(ContentBlock::query()->count())->toBe(0);
});

test('restoring a page links a section again only while it still equals the block', function () {
    $editor = User::factory()->editor()->create();
    [$page, $section] = pageWithCta();
    $this->actingAs($editor)->post(route('admin.pages.sections.share', [$page, $section]), ['name' => 'CTA']);
    $block = ContentBlock::query()->sole();
    $this->actingAs($editor)->delete(route('admin.pages.sections.destroy', [$page, $section]));
    $withLink = ContentRevision::query()->latest('id')->firstOrFail();

    $this->actingAs($editor)->post(route('admin.pages.revisions.restore', [$page, $withLink->id]));
    expect($page->sections()->sole()->content_block_id)->toBe($block->id);

    $block->update(['content' => HomeSectionType::Cta->contentClass()::from([...$block->content->toArray(), 'title' => 'Changed later'])]);
    $this->actingAs($editor)->post(route('admin.pages.revisions.restore', [$page, $withLink->id]));

    expect($page->sections()->sole()->content_block_id)->toBeNull();
});

test('a viewer cannot share, insert or delete blocks', function () {
    $viewer = User::factory()->viewer()->create();
    [$page, $section] = pageWithCta();
    $block = ContentBlock::factory()->create();

    $this->actingAs($viewer)->post(route('admin.pages.sections.share', [$page, $section]), ['name' => 'x'])->assertForbidden();
    $this->actingAs($viewer)->post(route('admin.pages.blocks.insert', $page), ['content_block_id' => $block->id])->assertForbidden();
    $this->actingAs($viewer)->delete(route('admin.pages.blocks.destroy', [$page, $block]))->assertForbidden();

    expect(ContentBlock::query()->count())->toBe(1)->and($page->sections()->count())->toBe(1)
        ->and($section->refresh()->content_block_id)->toBeNull();
});
