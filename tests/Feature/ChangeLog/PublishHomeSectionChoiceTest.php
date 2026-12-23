<?php

use App\Actions\ChangeLog\PublishChangeSet;
use App\Actions\ChangeLog\UndoChangeEntry;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Data\ChangeLog\ChangeSetData;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\HomeSectionType;
use App\Models\HomeSection;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use Illuminate\Support\Facades\Gate;
use Laravel\Ai\Tools\Request;

beforeEach(function (): void {
    config(['fortify.require_two_factor_for_admin' => false]);
});

/**
 * A set in which the chat filled one disabled home section.
 *
 * @return array{0: User, 1: ChatToolContext, 2: HomeSection}
 */
function choiceSet(HomeSectionType $type = HomeSectionType::Hero): array
{
    $actor = User::factory()->admin()->create();
    $context = new ChatToolContext($actor, app(ChangeRecorder::class)->open($actor, ChangeSetSource::Assistant, 'Podsumowanie'), 'en');
    $section = HomeSection::factory()->ofType($type)->create(['locale' => 'en', 'enabled' => false]);

    (new SaveHomeSectionDraftTool($context))->handle(new Request(['id' => $section->id, 'content' => '{"title":"Nowy naglowek"}']));

    return [$actor, $context, $section];
}

test('it enables only the sections the person chose', function () {
    [$actor, $context, $section] = choiceSet();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor, [$section->id]);

    expect($outcome->published)->toHaveCount(1)
        ->and($outcome->refused)->toBe([])
        ->and($section->fresh()->enabled)->toBeTrue();
});

test('it does not enable anything when the list is empty', function () {
    [$actor, $context, $section] = choiceSet();

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor);

    expect($outcome->kept)->toHaveCount(1)
        ->and($section->fresh()->enabled)->toBeFalse();
});

test('it ignores an id that no step of the set touched and reports it as refused', function () {
    [$actor, $context, $section] = choiceSet();
    $foreign = HomeSection::factory()->ofType(HomeSectionType::Faq)->create(['locale' => 'en', 'enabled' => false]);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor, [$foreign->id]);

    expect($foreign->fresh()->enabled)->toBeFalse()
        ->and($section->fresh()->enabled)->toBeFalse()
        ->and($outcome->refused)->toBe([['entryId' => 0, 'reason' => 'not_in_set']]);
});

test('it does not enable a section the actor may not update', function () {
    [$actor, $context, $section] = choiceSet();

    Gate::before(fn ($user, string $ability, array $arguments) => $ability === 'update' && ($arguments[0] ?? null) instanceof HomeSection ? false : null);

    $outcome = app(PublishChangeSet::class)->handle($context->set, $actor, [$section->id]);

    expect($section->fresh()->enabled)->toBeFalse()
        ->and($outcome->refused)->toHaveCount(1)
        ->and($outcome->refused[0]['reason'])->toBe('forbidden');
});

test('the request rejects ids that are not integers', function () {
    [$actor, $context] = choiceSet();

    $this->actingAs($actor)
        ->postJson(route('admin.change-sets.publish', $context->set), ['enable_home_sections' => ['abc']])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['enable_home_sections.0']);

    expect($context->set->fresh()->status->value)->toBe('open');
});

test('the set data lists the home sections its steps touched', function () {
    [, $context, $section] = choiceSet();

    $data = ChangeSetData::fromSet($context->set, $context->user);

    expect($data->homeSections)->toBe([['id' => $section->id, 'type' => 'hero', 'enabled' => false]]);
});

test('the set data does not list a section the set created', function () {
    [, $context, $section] = choiceSet();

    $context->set->entries()->update(['operation' => ChangeOperation::Create->value]);

    expect(ChangeSetData::fromSet($context->set, $context->user)->homeSections)->toBe([]);
});

test('the request rejects a list longer than 50 and a duplicated id, and publishes nothing', function () {
    [$actor, $context, $section] = choiceSet();
    $url = route('admin.change-sets.publish', $context->set);

    $this->actingAs($actor)->postJson($url, ['enable_home_sections' => range(1, 51)])
        ->assertStatus(422)->assertJsonValidationErrors(['enable_home_sections']);
    $this->actingAs($actor)->postJson($url, ['enable_home_sections' => [$section->id, $section->id]])
        ->assertStatus(422)->assertJsonValidationErrors(['enable_home_sections.0']);

    expect($section->fresh()->enabled)->toBeFalse()
        ->and($context->set->fresh()->status->value)->toBe('open');
});

test('a user who does not own the set gets 403 when publishing with a section choice', function () {
    [, $context, $section] = choiceSet();
    $other = User::factory()->admin()->create();

    $this->actingAs($other)
        ->postJson(route('admin.change-sets.publish', $context->set), ['enable_home_sections' => [$section->id]])
        ->assertForbidden();

    expect($section->fresh()->enabled)->toBeFalse();
});

test('a section whose step was undone is not listed and not enabled', function () {
    [$actor, $context, $section] = choiceSet();
    $entry = $context->set->entries()->sole();

    app(UndoChangeEntry::class)->handle($entry, $actor);

    expect(ChangeSetData::fromSet($context->set->fresh(), $context->user)->homeSections)->toBe([]);

    $outcome = app(PublishChangeSet::class)->handle($context->set->fresh(), $actor, [$section->id]);

    expect($section->fresh()->enabled)->toBeFalse()
        ->and($outcome->published)->toBe([])
        ->and($outcome->refused)->toBe([['entryId' => 0, 'reason' => 'not_in_set']]);
});

test('a section whose step was pruned is not listed', function () {
    [, $context] = choiceSet();
    $context->set->entries()->update(['pruned_at' => now()]);

    expect(ChangeSetData::fromSet($context->set->fresh(), $context->user)->homeSections)->toBe([]);
});
