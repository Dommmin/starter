<?php

use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Assistant\ChatSetHistory;

function historySet(User $user, string $conversation, array $attributes = []): ChangeSet
{
    return ChangeSet::factory()->create([
        'user_id' => $user->id,
        'conversation_id' => $conversation,
        ...$attributes,
    ]);
}

test('it describes a published earlier set of the same conversation', function () {
    $user = User::factory()->create();
    $earlier = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    foreach ([0, 1] as $position) {
        ChangeEntry::factory()->create(['change_set_id' => $earlier->id, 'position' => $position, 'operation' => ChangeOperation::Create]);
    }
    ChangeEntry::factory()->create(['change_set_id' => $earlier->id, 'position' => 2, 'operation' => ChangeOperation::Update]);
    $current = historySet($user, 'conv-1');

    $summary = ChatSetHistory::summary($current);

    expect($summary)->toContain("#{$earlier->id}")
        ->toContain('published')
        ->toContain('2 create')
        ->toContain('1 update');
});

test('it marks discarded and undone sets', function () {
    $user = User::factory()->create();
    $discarded = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Discarded]);
    $undone = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published, 'undone_at' => now()]);
    $current = historySet($user, 'conv-1');

    $summary = ChatSetHistory::summary($current);

    expect($summary)->toContain("#{$discarded->id}: discarded")
        ->toContain("#{$undone->id}: undone")
        ->not->toContain("#{$undone->id}: published");
});

test('it ignores sets of other conversations and other users', function () {
    $user = User::factory()->create();
    $other = historySet($user, 'conv-other');
    $foreign = historySet(User::factory()->create(), 'conv-1');
    $current = historySet($user, 'conv-1');

    expect(ChatSetHistory::summary($current))->toBeNull();
    expect($other->id)->not->toBe($foreign->id);
});

test('it returns null for the first message', function () {
    $user = User::factory()->create();

    expect(ChatSetHistory::summary(historySet($user, 'conv-1')))->toBeNull();
    expect(ChatSetHistory::summary(ChangeSet::factory()->create(['user_id' => $user->id, 'conversation_id' => null])))->toBeNull();
});

test('it does not include the current set and keeps at most five earlier ones', function () {
    $user = User::factory()->create();
    $sets = collect(range(1, 7))->map(fn () => historySet($user, 'conv-1'));
    $current = historySet($user, 'conv-1');

    $summary = ChatSetHistory::summary($current);

    expect(substr_count($summary, "\n") + 1)->toBe(5)
        ->and($summary)->not->toContain("#{$current->id}:")
        ->toContain("#{$sets->last()->id}:")
        ->not->toContain("#{$sets->first()->id}:");
});

test('the agent instructions carry the earlier sets', function () {
    $user = User::factory()->create();
    $earlier = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    $current = historySet($user, 'conv-1');

    $instructions = (string) (new SiteBuilderAgent(new ChatToolContext($user, $current, 'en')))->instructions();

    expect($instructions)->toContain('Earlier sets of this conversation')
        ->toContain("#{$earlier->id}: published");
});

test('it describes settings proposals apart from the record steps', function () {
    $user = User::factory()->create();
    $morph = (new SiteSetting)->getMorphClass();
    $applied = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    ChangeEntry::factory()->create(['change_set_id' => $applied->id, 'position' => 0, 'operation' => ChangeOperation::Update, 'subject_type' => $morph, 'subject_id' => 1, 'before' => ['site_name' => 'A'], 'after' => ['site_name' => 'B', '_published_by_set' => true]]);
    $waiting = historySet($user, 'conv-1');
    ChangeEntry::factory()->create(['change_set_id' => $waiting->id, 'position' => 0, 'operation' => ChangeOperation::Update, 'subject_type' => $morph, 'subject_id' => 1, 'before' => ['site_name' => 'A'], 'after' => ['site_name' => 'B']]);
    ChangeEntry::factory()->create(['change_set_id' => $waiting->id, 'position' => 1, 'operation' => ChangeOperation::Update]);
    $current = historySet($user, 'conv-1');

    $summary = ChatSetHistory::summary($current);

    expect($summary)->toContain("#{$applied->id}: published, 1 site settings proposal applied")
        ->toContain("#{$waiting->id}: open, 1 update, 1 site settings proposal not applied");
});

test('the instructions say that settings proposals and ticked sections go live only when the person publishes the set', function () {
    $user = User::factory()->create();
    historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    $current = historySet($user, 'conv-1');

    $instructions = (string) (new SiteBuilderAgent(new ChatToolContext($user, $current, 'en')))->instructions();

    expect($instructions)->toContain('site settings proposal')
        ->toContain('home sections the person ticked')
        ->toContain('SEO title and description')
        ->toContain('an empty value clears one')
        ->not->toContain('Never say that something is live unless its set is published and it was a new record');
});

test('the instructions state plainly that a published set is live and that this section is certain', function () {
    $user = User::factory()->create();
    $published = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    $current = historySet($user, 'conv-1');

    $instructions = (string) (new SiteBuilderAgent(new ChatToolContext($user, $current, 'en')))->instructions();

    expect($instructions)
        ->toContain("Set #{$published->id} was published by the person: what it created is live on the site now; records that existed before it, and home sections the person did not tick, keep their previous state.")
        ->not->toContain('records are live on the site now')
        ->toContain('This section is certain; do not write that you do not know what was published.')
        ->toContain('trust list_content: published is live, draft is still a draft.')
        ->toContain('do not point out a discrepancy and do not tell the person to publish it again. This applies only to records that show as published.')
        ->not->toContain('stay drafts (working copies) until the person publishes them');
});

test('an open, discarded or undone set gets no published line', function () {
    $user = User::factory()->create();
    historySet($user, 'conv-1');
    historySet($user, 'conv-1', ['status' => ChangeSetStatus::Discarded]);
    historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published, 'undone_at' => now()]);
    $current = historySet($user, 'conv-1');

    $instructions = (string) (new SiteBuilderAgent(new ChatToolContext($user, $current, 'en')))->instructions();

    expect($instructions)->not->toContain('was published by the person')
        ->toContain('An open set is not live');
});

test('every published earlier set gets its own notice line', function () {
    $user = User::factory()->create();
    $first = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    $second = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);
    $current = historySet($user, 'conv-1');

    $notices = ChatSetHistory::publishedNotices($current);

    expect($notices)->toHaveCount(2)
        ->and($notices[0])->toStartWith("Set #{$first->id} was published")
        ->and($notices[1])->toStartWith("Set #{$second->id} was published");
});

/**
 * A published set with created entries; the flags tell which ones the set
 * really applied and which one was undone afterwards.
 *
 * @param  list<array{applied: bool, undone?: bool}>  $steps
 */
function publishedSetWithSteps(User $user, array $steps): ChangeSet
{
    $set = historySet($user, 'conv-1', ['status' => ChangeSetStatus::Published]);

    foreach ($steps as $position => $step) {
        ChangeEntry::factory()->create([
            'change_set_id' => $set->id,
            'position' => $position,
            'operation' => ChangeOperation::Create,
            'after' => $step['applied'] ? ['_published_by_set' => true] : [],
            'undone_at' => ($step['undone'] ?? false) ? now() : null,
        ]);
    }

    return $set;
}

test('a published set whose steps were all undone one by one gets no published notice', function () {
    $user = User::factory()->create();
    publishedSetWithSteps($user, [['applied' => true, 'undone' => true], ['applied' => true, 'undone' => true]]);
    $current = historySet($user, 'conv-1');

    expect(ChatSetHistory::publishedNotices($current))->toBe([]);
});

test('a partly undone published set says only part of it is in effect', function () {
    $user = User::factory()->create();
    $set = publishedSetWithSteps($user, [['applied' => true], ['applied' => true, 'undone' => true]]);
    $current = historySet($user, 'conv-1');

    $notices = ChatSetHistory::publishedNotices($current);

    expect($notices)->toHaveCount(1)
        ->and($notices[0])->toContain("Set #{$set->id}")
        ->toContain('only part of it is in effect')
        ->toContain('1 of its published steps are live, 1 were undone later')
        ->not->toContain('what it created is live on the site now');
});

test('a step rejected at publishing is not announced as live', function () {
    $user = User::factory()->create();
    publishedSetWithSteps($user, [['applied' => true], ['applied' => false]]);
    $current = historySet($user, 'conv-1');

    $notices = ChatSetHistory::publishedNotices($current);

    expect($notices)->toHaveCount(1)
        ->and($notices[0])->toContain('1 were rejected at publishing')
        ->not->toContain('what it created is live on the site now');
});

test('a published set that applied none of its steps gets no published notice', function () {
    $user = User::factory()->create();
    publishedSetWithSteps($user, [['applied' => false]]);
    $current = historySet($user, 'conv-1');

    expect(ChatSetHistory::publishedNotices($current))->toBe([]);
});

test('a fully applied published set keeps the plain live notice', function () {
    $user = User::factory()->create();
    $set = publishedSetWithSteps($user, [['applied' => true], ['applied' => true]]);
    $current = historySet($user, 'conv-1');

    expect(ChatSetHistory::publishedNotices($current))->toBe(["Set #{$set->id} was published by the person: what it created is live on the site now; records that existed before it, and home sections the person did not tick, keep their previous state."]);
});
