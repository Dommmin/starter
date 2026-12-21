<?php

use App\Ai\Agents\SiteBuilderAgent;
use App\Enums\ChangeSetStatus;
use App\Enums\ChatRunStatus;
use App\Jobs\RunChatMessage;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'assistant.enabled' => true,
        'assistant.features.chat' => true,
        'assistant.monthly_token_budget' => 10_000,
        'queue.default' => 'redis',
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
    Queue::fake();
    SiteBuilderAgent::fake()->preventStrayPrompts();
    $this->freezeSecond();
});

/**
 * A conversation row of the laravel/ai package with its author.
 */
function chatRouteConversation(User $user, CarbonInterface $updatedAt, string $title = 'Synthetic conversation'): string
{
    $id = (string) Str::uuid();

    DB::table('agent_conversations')->insert([
        'id' => $id,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->id,
        'title' => $title,
        'created_at' => $updatedAt,
        'updated_at' => $updatedAt,
    ]);

    return $id;
}

/**
 * A message row of the laravel/ai package, with tool payloads the screen must never receive.
 */
function chatRouteMessage(string $conversationId, User $user, CarbonInterface $createdAt, string $role = 'user', string $content = 'Synthetic prompt'): string
{
    $id = (string) Str::uuid();

    DB::table('agent_conversation_messages')->insert([
        'id' => $id,
        'conversation_id' => $conversationId,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->id,
        'agent' => 'site_builder',
        'role' => $role,
        'content' => $content,
        'attachments' => '["private-attachment"]',
        'steps' => '[{"tool":"SavePageDraftTool","arguments":{"title":"Secret draft"}}]',
        'usage' => '{"inputTokens":120}',
        'meta' => '{"model":"claude-haiku-5-5"}',
        'status' => 'completed',
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);

    return $id;
}

/**
 * The props of the rendered Inertia page.
 *
 * @return array<string, mixed>
 */
function chatPageProps(TestResponse $response): array
{
    return $response->viewData('page')['props'];
}

test('the author sees their own conversations with the messages of the chosen one', function () {
    $author = User::factory()->editor()->create();
    $other = User::factory()->editor()->create();
    $older = chatRouteConversation($author, now()->subDays(2), 'Starsza rozmowa');
    $newer = chatRouteConversation($author, now()->subDay(), 'Nowsza rozmowa');
    $foreign = chatRouteConversation($other, now(), 'Cudza rozmowa');
    chatRouteMessage($older, $author, now()->subDays(2));
    chatRouteMessage($newer, $author, now()->subDay()->addMinute(), 'user', 'Dodaj stronę z kontaktem');
    chatRouteMessage($newer, $author, now()->subDay()->addMinutes(2), 'assistant', 'Zapisano szkic strony.');
    chatRouteMessage($foreign, $other, now(), 'user', 'Cudza wiadomość');

    $response = $this->actingAs($author)
        ->get(route('admin.assistant.chat', $newer))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/assistant/chat')
            ->where('conversationId', $newer)
            ->where('available', true)
            ->where('reason', null)
            ->where('run', null)
            ->has('changeSets', 0)
            ->has('conversations', 2)
            ->has('messages', 2));

    $props = chatPageProps($response);

    expect(array_column($props['conversations'], 'id'))->toBe([$newer, $older])
        ->and($props['conversations'][0])->toBe([
            'id' => $newer,
            'title' => 'Nowsza rozmowa',
            'updatedAt' => now()->subDay()->toIso8601String(),
        ])
        ->and(array_column($props['messages'], 'role'))->toBe(['user', 'assistant'])
        ->and(array_column($props['messages'], 'content'))->toBe(['Dodaj stronę z kontaktem', 'Zapisano szkic strony.'])
        ->and(array_keys($props['messages'][0]))->toBe(['role', 'content', 'createdAt'])
        ->and(json_encode($props))->not->toContain('SavePageDraftTool')
        ->and(json_encode($props))->not->toContain('private-attachment')
        ->and(json_encode($props))->not->toContain('claude-haiku-5-5')
        ->and(json_encode($props))->not->toContain('Cudza');
});

test('the list keeps the 30 newest conversations and the thread the 50 newest messages', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());

    foreach (range(1, 35) as $index) {
        chatRouteConversation($author, now()->subMinutes($index), 'Rozmowa '.$index);
    }

    foreach (range(1, 60) as $index) {
        chatRouteMessage($conversation, $author, now()->subMinutes(60 - $index), 'user', 'Wiadomość '.$index);
    }

    $props = chatPageProps($this->actingAs($author)->get(route('admin.assistant.chat', $conversation))->assertOk());

    expect($props['conversations'])->toHaveCount(30)
        ->and($props['messages'])->toHaveCount(50)
        ->and($props['messages'][0]['content'])->toBe('Wiadomość 11')
        ->and($props['messages'][49]['content'])->toBe('Wiadomość 60');
});

test('the screen without a conversation lists the conversations and no messages', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    chatRouteMessage($conversation, $author, now());

    $this->actingAs($author)
        ->get(route('admin.assistant.chat'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/assistant/chat')
            ->where('conversationId', null)
            ->has('conversations', 1)
            ->has('messages', 0)
            ->where('run', null)
            ->has('changeSets', 0));
});

test('the last run of the conversation and its change set are exposed', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    $set = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation]);
    ChangeEntry::factory()->create(['change_set_id' => $set->id]);
    ChatMessageRun::factory()->create([
        'conversation_id' => $conversation,
        'user_id' => $author->id,
        'change_set_id' => $set->id,
        'status' => ChatRunStatus::Running,
    ]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('run.status', ChatRunStatus::Running->value)
            ->where('run.error', null)
            ->has('changeSets', 1)
            ->where('changeSets.0.id', $set->id)
            ->has('changeSets.0.entries', 1));

    $failed = ChatMessageRun::factory()->failed('provider')->create([
        'conversation_id' => $conversation,
        'user_id' => $author->id,
        'change_set_id' => null,
        'created_at' => now()->addMinute(),
    ]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('run.id', $failed->id)
            ->where('run.status', ChatRunStatus::Failed->value)
            ->where('run.error', 'provider')
            // The open set of the earlier message stays on the screen.
            ->has('changeSets', 1)
            ->where('changeSets.0.id', $set->id));
});

test('every open set of the conversation stays visible, with the closed set of the last run', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    $other = chatRouteConversation($author, now());

    $first = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'created_at' => now()->subMinutes(5)]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Discarded, 'created_at' => now()->subMinutes(4)]);
    $second = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'created_at' => now()->subMinutes(3)]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $other]);
    ChangeSet::factory()->create(['conversation_id' => $conversation]);

    // A later message wrote nothing: its own empty set was removed.
    ChatMessageRun::factory()->create([
        'conversation_id' => $conversation,
        'user_id' => $author->id,
        'change_set_id' => null,
        'status' => ChatRunStatus::Done,
    ]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('changeSets', 2)
            ->where('changeSets.0.id', $first->id)
            ->where('changeSets.1.id', $second->id));

    $published = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Published]);
    ChatMessageRun::factory()->create([
        'conversation_id' => $conversation,
        'user_id' => $author->id,
        'change_set_id' => $published->id,
        'status' => ChatRunStatus::Done,
        'created_at' => now()->addMinute(),
    ]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('changeSets', 3)
            ->where('changeSets.2.id', $published->id)
            ->where('changeSets.2.status', ChangeSetStatus::Published->value));
});

test('a conversation of another user is refused and the model is never called', function () {
    $author = User::factory()->editor()->create();
    $other = User::factory()->editor()->create();
    $foreign = chatRouteConversation($author, now());
    chatRouteMessage($foreign, $author, now());

    $this->actingAs($other)->get(route('admin.assistant.chat', $foreign))->assertForbidden();

    $this->actingAs($other)
        ->post(route('admin.assistant.chat.send'), [
            'conversation_id' => $foreign,
            'prompt' => 'Zmień cudzą rozmowę',
        ])
        ->assertForbidden();

    SiteBuilderAgent::assertNeverPrompted();
    Queue::assertNothingPushed();
    expect(ChatMessageRun::query()->count())->toBe(0)
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(1);
});

test('a viewer may neither open the chat nor send a message', function () {
    $viewer = User::factory()->viewer()->create();

    $this->actingAs($viewer)->get(route('admin.assistant.chat'))->assertForbidden();

    $this->actingAs($viewer)
        ->post(route('admin.assistant.chat.send'), ['prompt' => 'Dodaj stronę'])
        ->assertForbidden();

    SiteBuilderAgent::assertNeverPrompted();
    Queue::assertNothingPushed();
    expect(ChatMessageRun::query()->count())->toBe(0);
});

test('the screen says the chat is unavailable with its reason and refuses the message', function (array $config, string $reason) {
    config($config);
    $author = User::factory()->editor()->create();

    $this->actingAs($author)
        ->get(route('admin.assistant.chat'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/assistant/chat')
            ->where('available', false)
            ->where('reason', $reason));

    $this->actingAs($author)
        ->post(route('admin.assistant.chat.send'), ['prompt' => 'Dodaj stronę'])
        ->assertNotFound();

    SiteBuilderAgent::assertNeverPrompted();
    Queue::assertNothingPushed();
    expect(ChatMessageRun::query()->count())->toBe(0);
})->with([
    'assistant disabled' => [['assistant.enabled' => false], 'disabled'],
    'feature disabled' => [['assistant.features.chat' => false], 'feature'],
    'no api key' => [['ai.providers.anthropic.key' => null], 'provider'],
    'no redis queue' => [['queue.default' => 'sync'], 'queue'],
]);

test('sending a message queues the run and comes back to the conversation', function () {
    $author = User::factory()->editor()->create();

    $this->actingAs($author)
        ->post(route('admin.assistant.chat.send'), ['prompt' => 'Dodaj stronę z kontaktem'])
        ->assertRedirect(route('admin.assistant.chat', DB::table('agent_conversations')->value('id')));

    $run = ChatMessageRun::query()->sole();

    expect($run->user_id)->toBe($author->id)
        ->and($run->status)->toBe(ChatRunStatus::Queued)
        ->and($run->changeSet->conversation_id)->toBe($run->conversation_id);

    Queue::assertPushed(RunChatMessage::class, fn (RunChatMessage $job): bool => $job->runId === $run->id
        && $job->prompt === 'Dodaj stronę z kontaktem');
    SiteBuilderAgent::assertNeverPrompted();
});

test('a message sent to an own conversation waits for the answer of the running one', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    ChatMessageRun::factory()->create([
        'conversation_id' => $conversation,
        'user_id' => $author->id,
        'status' => ChatRunStatus::Running,
    ]);

    $this->actingAs($author)
        ->from(route('admin.assistant.chat', $conversation))
        ->post(route('admin.assistant.chat.send'), [
            'conversation_id' => $conversation,
            'prompt' => 'Druga wiadomość',
        ])
        ->assertSessionHasErrors('prompt');

    Queue::assertNothingPushed();
    expect(ChatMessageRun::query()->count())->toBe(1);
});

test('the prompt is validated', function (array $body, string $field) {
    $author = User::factory()->editor()->create();

    $this->actingAs($author)
        ->post(route('admin.assistant.chat.send'), $body)
        ->assertSessionHasErrors($field);

    Queue::assertNothingPushed();
    expect(ChatMessageRun::query()->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(0);
})->with([
    'no prompt' => [['conversation_id' => null], 'prompt'],
    'empty prompt' => [['prompt' => ''], 'prompt'],
    'prompt too long' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
    'prompt not a string' => [['prompt' => ['tablica']], 'prompt'],
    'malformed conversation id' => [['conversation_id' => 'not-a-uuid', 'prompt' => 'Dodaj stronę'], 'conversation_id'],
]);

test('the prompt of exactly 4000 characters is accepted', function () {
    $author = User::factory()->editor()->create();

    $this->actingAs($author)
        ->post(route('admin.assistant.chat.send'), ['prompt' => str_repeat('a', 4000)])
        ->assertSessionHasNoErrors();

    expect(ChatMessageRun::query()->count())->toBe(1);
});

test('older published sets of the conversation stay on the screen so they can be undone, newest first', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    $other = chatRouteConversation($author, now());

    $open = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'created_at' => now()->subMinutes(10)]);
    $older = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Published, 'created_at' => now()->subMinutes(9)]);
    $newer = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Published, 'created_at' => now()->subMinutes(2)]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Published, 'undone_at' => now(), 'created_at' => now()->subMinutes(5)]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Discarded, 'created_at' => now()->subMinutes(4)]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $other, 'status' => ChangeSetStatus::Published]);
    ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => null, 'source' => 'undo', 'status' => ChangeSetStatus::Published]);
    ChangeSet::factory()->create(['conversation_id' => $conversation, 'status' => ChangeSetStatus::Published]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('changeSets', 3)
            ->where('changeSets.0.id', $open->id)
            ->where('changeSets.1.id', $newer->id)
            ->where('changeSets.2.id', $older->id));
});

test('at most ten published sets of the conversation are listed, the newest ones', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());

    $sets = collect(range(1, 12))->map(fn (int $minutes) => ChangeSet::factory()->create([
        'user_id' => $author->id,
        'conversation_id' => $conversation,
        'status' => ChangeSetStatus::Published,
        'created_at' => now()->subMinutes(30 - $minutes),
    ]));

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('changeSets', 10)
            ->where('changeSets.0.id', $sets->last()->id)
            ->where('changeSets.9.id', $sets[2]->id));
});

test('the closed set of the last run is listed once even when it is a published one', function () {
    $author = User::factory()->editor()->create();
    $conversation = chatRouteConversation($author, now());
    $published = ChangeSet::factory()->create(['user_id' => $author->id, 'conversation_id' => $conversation, 'status' => ChangeSetStatus::Published]);
    ChatMessageRun::factory()->create(['conversation_id' => $conversation, 'user_id' => $author->id, 'change_set_id' => $published->id, 'status' => ChatRunStatus::Done]);

    $this->actingAs($author)
        ->get(route('admin.assistant.chat', $conversation))
        ->assertInertia(fn (Assert $page) => $page
            ->has('changeSets', 1)
            ->where('changeSets.0.id', $published->id));
});
