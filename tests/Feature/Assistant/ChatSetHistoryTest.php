<?php

use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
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
