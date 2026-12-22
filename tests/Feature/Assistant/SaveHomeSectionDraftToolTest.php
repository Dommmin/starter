<?php

use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Enums\HomeSectionType;
use App\Models\ChangeSet;
use App\Models\HomeSection;
use App\Models\User;
use Database\Seeders\HomeSectionSeeder;
use Laravel\Ai\Tools\Request;

/**
 * A disabled section holding the demo content of the seeder, which is what a
 * real site stores (buttons and items present).
 */
function seededSection(HomeSectionType $type): HomeSection
{
    return HomeSection::factory()->create([
        'locale' => 'en',
        'type' => $type,
        'enabled' => false,
        'content' => HomeSectionSeeder::landingContent($type, 'en'),
    ]);
}

/**
 * @param  array<string, mixed>|string  $content
 * @return array<string, mixed>
 */
function saveSection(HomeSection $section, array|string $content): array
{
    $user = User::factory()->editor()->create();
    $context = new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en');
    $json = is_string($content) ? $content : json_encode($content, JSON_THROW_ON_ERROR);

    return json_decode(
        (string) (new SaveHomeSectionDraftTool($context))->handle(new Request(['id' => $section->id, 'content' => $json])),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

test('accepts a dotted key for a button label of the hero', function () {
    $section = seededSection(HomeSectionType::Hero);
    $target = $section->content->primaryAction->target;

    $output = saveSection($section, ['primaryAction.label' => 'Napisz do nas']);

    $content = HomeSection::query()->findOrFail($section->id)->content;

    expect($output['status'])->toBe('saved')
        ->and($content->primaryAction->label)->toBe('Napisz do nas')
        ->and($content->primaryAction->target)->toBe($target);
});

test('accepts a nested object for the buttons of the hero and the cta', function () {
    $hero = seededSection(HomeSectionType::Hero);
    $cta = seededSection(HomeSectionType::Cta);

    $heroOutput = saveSection($hero, ['title' => 'Nowy', 'primaryAction' => ['label' => 'Zadzwoń'], 'secondaryAction' => ['label' => 'Czytaj']]);
    $ctaOutput = saveSection($cta, ['primaryAction' => ['label' => 'Start']]);

    $heroContent = HomeSection::query()->findOrFail($hero->id)->content;

    expect($heroOutput['status'])->toBe('saved')
        ->and($heroContent->title)->toBe('Nowy')
        ->and($heroContent->primaryAction->label)->toBe('Zadzwoń')
        ->and($heroContent->secondaryAction->label)->toBe('Czytaj')
        ->and($ctaOutput['status'])->toBe('saved')
        ->and(HomeSection::query()->findOrFail($cta->id)->content->primaryAction->label)->toBe('Start');
});

test('accepts the items of the features as a list and as dotted keys', function () {
    $section = seededSection(HomeSectionType::Features);
    $icon = $section->content->items[0]->icon;

    $dotted = saveSection($section, ['items.0.title' => 'Pierwszy', 'items.1.description' => 'Opis drugiego']);
    $nested = saveSection($section, ['items' => [['title' => 'A', 'description' => 'Opis A'], ['title' => 'B']]]);

    $items = HomeSection::query()->findOrFail($section->id)->content->items;

    expect($dotted['status'])->toBe('saved')
        ->and($nested['status'])->toBe('saved')
        ->and($items[0]->title)->toBe('A')
        ->and($items[0]->description)->toBe('Opis A')
        ->and($items[0]->icon)->toBe($icon)
        ->and($items[1]->title)->toBe('B')
        ->and($items)->toHaveCount(4);
});

test('still refuses fields that are not on the list, also nested', function (array $content) {
    $hero = seededSection(HomeSectionType::Hero);
    $features = seededSection(HomeSectionType::Features);
    $before = $hero->content->toArray();

    $output = saveSection(str_starts_with((string) array_key_first($content), 'items') ? $features : $hero, $content);

    expect($output['status'])->toBe('refused')
        ->and(HomeSection::query()->findOrFail($hero->id)->content->toArray())->toBe($before);
})->with([
    'target dotted' => [['primaryAction.target' => 'articles']],
    'target nested without label' => [['primaryAction' => ['target' => 'articles']]],
    'target outside the list' => [['primaryAction' => ['label' => 'X', 'target' => 'login']]],
    'page id nested' => [['primaryAction' => ['pageId' => 3]]],
    'image' => [['imageId' => 7]],
    'icon nested' => [['items' => [['icon' => 'zap']]]],
    'unknown dotted' => [['items.0.url' => 'https://example.org']],
    'item beyond the stored ones' => [['items.9.title' => 'X']],
    'non-text value' => [['title' => ['a']]],
]);

test('refuses a button label while the section has no button yet', function () {
    $section = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);

    $output = saveSection($section, ['primaryAction' => ['label' => 'Start']]);

    expect($output['status'])->toBe('refused')
        ->and(HomeSection::query()->findOrFail($section->id)->content->primaryAction)->toBeNull();
});

test('creates a button of the hero and the cta from a label and an allowed target', function (string $type, string $button, string $target) {
    $section = HomeSection::factory()->ofType(HomeSectionType::from($type))->create(['locale' => 'en', 'enabled' => false]);

    $output = saveSection($section, [$button => ['label' => 'Zobacz usługi', 'target' => $target]]);

    $action = HomeSection::query()->findOrFail($section->id)->content->{$button};

    expect($output['status'])->toBe('saved')
        ->and($action->label)->toBe('Zobacz usługi')
        ->and($action->target->value)->toBe($target)
        ->and($action->pageId)->toBeNull();
})->with([
    'hero primary' => ['hero', 'primaryAction', 'services'],
    'hero secondary' => ['hero', 'secondaryAction', 'articles'],
    'cta primary' => ['cta', 'primaryAction', 'contact'],
    'cta secondary' => ['cta', 'secondaryAction', 'projects'],
]);

test('creates a button from dotted keys and changes the target of an existing one', function () {
    $new = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);
    $existing = seededSection(HomeSectionType::Cta);

    $first = saveSection($new, ['primaryAction.label' => 'Start', 'primaryAction.target' => 'services']);
    $second = saveSection($existing, ['primaryAction' => ['label' => 'Pisz', 'target' => 'contact']]);

    expect($first['status'])->toBe('saved')
        ->and(HomeSection::query()->findOrFail($new->id)->content->primaryAction->target->value)->toBe('services')
        ->and($second['status'])->toBe('saved')
        ->and(HomeSection::query()->findOrFail($existing->id)->content->primaryAction->target->value)->toBe('contact');
});

test('refuses a button target outside the closed list and stores nothing', function (array $action) {
    $section = HomeSection::factory()->ofType(HomeSectionType::Hero)->create(['locale' => 'en', 'enabled' => false]);

    $output = saveSection($section, ['title' => 'Nowy', 'primaryAction' => $action]);

    $stored = HomeSection::query()->findOrFail($section->id)->content;

    expect($output['status'])->toBe('refused')
        ->and($stored->primaryAction)->toBeNull()
        ->and($stored->title)->toBe($section->content->title);
})->with([
    'login' => [['label' => 'X', 'target' => 'login']],
    'register' => [['label' => 'X', 'target' => 'register']],
    'booking' => [['label' => 'X', 'target' => 'booking']],
    'page' => [['label' => 'X', 'target' => 'page', 'pageId' => 1]],
    'portfolio' => [['label' => 'X', 'target' => 'portfolio']],
    'url' => [['label' => 'X', 'target' => 'https://example.org']],
    'text' => [['label' => 'X', 'target' => 'dowolny']],
    'page id with allowed target' => [['label' => 'X', 'target' => 'contact', 'pageId' => 1]],
    'missing target' => [['label' => 'X']],
]);

test('refuses a button on a section type without buttons', function () {
    $section = HomeSection::factory()->ofType(HomeSectionType::Faq)->create(['locale' => 'en', 'enabled' => false]);
    $before = $section->content->toArray();

    $output = saveSection($section, ['primaryAction' => ['label' => 'X', 'target' => 'contact']]);

    expect($output['status'])->toBe('refused')
        ->and(HomeSection::query()->findOrFail($section->id)->content->toArray())->toEqual($before);
});

test('adds items to an empty list, one after another', function (string $type, array $items, array $expected) {
    $section = seededSection(HomeSectionType::from($type));
    $section->update(['content' => $section->type->contentClass()::from(['title' => 'Title', 'items' => []])]);

    $output = saveSection($section->refresh(), ['items' => $items]);

    $stored = HomeSection::query()->findOrFail($section->id)->content->toArray()['items'];

    expect($output['status'])->toBe('saved')
        ->and($stored)->toHaveCount(count($items))
        ->and($stored[0])->toMatchArray($expected);
})->with([
    'features' => ['features', [['title' => 'Measure', 'description' => 'We visit.'], ['title' => 'Draw', 'description' => 'Two layouts.']], ['title' => 'Measure', 'icon' => null]],
    'team' => ['team', [['name' => 'Lena', 'role' => 'Designer']], ['name' => 'Lena', 'bio' => null, 'photoId' => null, 'skills' => []]],
    'portfolio' => ['portfolio', [['title' => 'House', 'description' => '186 m2']], ['title' => 'House', 'imageId' => null, 'url' => null]],
    'pricing' => ['pricing', [['name' => 'Consultation']], ['name' => 'Consultation', 'priceMinor' => null, 'currency' => 'PLN', 'highlighted' => false]],
]);

test('refuses a new item that leaves a gap, lacks a required field or invents a quote', function (string $type, array $content) {
    $section = seededSection(HomeSectionType::from($type));
    $section->update(['content' => $section->type->contentClass()::from(['title' => 'Title', 'items' => []])]);
    $before = $section->refresh()->content->toArray();

    $output = saveSection($section, $content);

    expect($output['status'])->toBe('refused')
        ->and(HomeSection::query()->findOrFail($section->id)->content->toArray())->toBe($before);
})->with([
    'gap' => ['team', ['items.1.name' => 'Lena', 'items.1.role' => 'Designer']],
    'no role' => ['team', ['items' => [['name' => 'Lena']]]],
    'testimonial' => ['testimonials', ['items' => [['author' => 'Ann', 'quote' => 'Great.']]]],
]);
