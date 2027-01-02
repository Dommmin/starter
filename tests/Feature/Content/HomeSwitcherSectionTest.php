<?php

use App\Data\Home\HomeActionData;
use App\Data\Home\SwitcherContentData;
use App\Data\Home\SwitcherItemData;
use App\Enums\HomeLinkTarget;
use App\Enums\HomeSectionType;
use App\Models\AuditLog;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('switcher views are rendered with their photo and action', function () {
    $photo = MediaAsset::factory()->withVariants()->create(['alt' => 'Living room']);
    HomeSection::factory()->ofType(HomeSectionType::Switcher)->enabled()->create(['content' => new SwitcherContentData(items: [
        new SwitcherItemData(label: 'Living', title: 'Living room', text: 'South facing.', imageId: $photo->id, action: new HomeActionData(label: 'Ask us', target: HomeLinkTarget::Contact)),
        new SwitcherItemData(label: 'Bath', title: 'Bathroom', text: 'Stone and oak.'),
    ])]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('sections.0.type', 'switcher')
            ->where('sections.0.anchor', 'switcher')
            ->where('sections.0.content.items.0.imageAlt', 'Living room')
            ->where('sections.0.content.items.0.action.label', 'Ask us')
            ->where('sections.0.content.items.1.image', null)
            ->where('sections.0.content.items.1.action', null)
        );
});

test('a switcher without views is left out of the page', function () {
    HomeSection::factory()->ofType(HomeSectionType::Switcher)->enabled()->create();

    $this->get('/')->assertOk()->assertInertia(fn (Assert $inertia) => $inertia->has('sections', 0));
});

test('an editor saves switcher views', function () {
    $section = HomeSection::factory()->ofType(HomeSectionType::Switcher)->create();
    $view = ['label' => 'Living', 'title' => 'Living room', 'text' => 'South facing.', 'imageId' => null, 'action' => null];

    $this->actingAs(User::factory()->editor()->create())->put(route('admin.home-sections.update', $section), [
        'updated_at' => $section->updated_at?->toIso8601String(),
        'content' => ['title' => 'Rooms', 'description' => null, 'items' => [$view, $view]],
    ])->assertSessionHasNoErrors();

    $content = $section->fresh()?->content;
    expect($content)->toBeInstanceOf(SwitcherContentData::class)
        ->and($content?->items)->toHaveCount(2)
        ->and($content?->items[0]->label)->toBe('Living');
});

test('invalid switcher views are refused', function (array $items, string $error) {
    $section = HomeSection::factory()->ofType(HomeSectionType::Switcher)->create();

    $this->actingAs(User::factory()->editor()->create())->putJson(route('admin.home-sections.update', $section), [
        'updated_at' => $section->updated_at?->toIso8601String(),
        'content' => ['title' => null, 'description' => null, 'items' => $items],
    ])->assertUnprocessable()->assertJsonValidationErrors($error);

    expect($section->fresh()?->content->items)->toBe([])
        ->and(AuditLog::query()->count())->toBe(0);
})->with(function () {
    $view = ['label' => 'A', 'title' => 'B', 'text' => 'C', 'imageId' => null, 'action' => null];

    return [
        'too many views' => [array_fill(0, 7, $view), 'content.items'],
        'no label' => [[[...$view, 'label' => '']], 'content.items.0.label'],
        'markup' => [[[...$view, 'text' => '<b>x</b>']], 'content.items.0.text'],
        'extra key' => [[[...$view, 'html' => 'x']], 'content.items.0'],
        'unknown link target' => [[[...$view, 'action' => ['label' => 'Go', 'target' => 'script', 'pageId' => null]]], 'content.items.0.action.target'],
    ];
});
