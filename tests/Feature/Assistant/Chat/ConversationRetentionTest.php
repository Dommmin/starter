<?php

use App\Enums\AssistantFeature;
use App\Enums\ChatRunStatus;
use App\Models\ChatMessageRun;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function () {
    config([
        'assistant.enabled' => true,
        'assistant.features.chat' => true,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
});

/**
 * A conversation row of the laravel/ai package, with its author.
 */
function chatConversation(User $user, CarbonInterface $updatedAt): string
{
    $id = (string) Str::uuid();

    DB::table('agent_conversations')->insert([
        'id' => $id,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->id,
        'title' => 'Synthetic conversation',
        'created_at' => $updatedAt,
        'updated_at' => $updatedAt,
    ]);

    return $id;
}

/**
 * A message row of the laravel/ai package.
 */
function chatMessage(string $conversationId, User $user, CarbonInterface $updatedAt): string
{
    $id = (string) Str::uuid();

    DB::table('agent_conversation_messages')->insert([
        'id' => $id,
        'conversation_id' => $conversationId,
        'participant_type' => $user->getMorphClass(),
        'participant_id' => $user->id,
        'agent' => 'site_builder',
        'role' => 'user',
        'content' => 'Synthetic prompt',
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'status' => 'completed',
        'created_at' => $updatedAt,
        'updated_at' => $updatedAt,
    ]);

    return $id;
}

test('prunes conversations older than 30 days with their messages', function () {
    config(['assistant.chat.retention_days' => 30]);
    $this->freezeSecond();

    $user = User::factory()->editor()->create();
    $old = chatConversation($user, now()->subDays(31));
    chatMessage($old, $user, now()->subDays(31));
    chatMessage($old, $user, now()->subDays(31));
    $run = ChatMessageRun::factory()->create([
        'conversation_id' => $old,
        'user_id' => $user->id,
        'status' => ChatRunStatus::Done,
    ]);

    $this->artisan('assistant:prune-conversations')
        ->expectsOutputToContain('Deleted 1 assistant conversations')
        ->assertSuccessful();

    expect(DB::table('agent_conversations')->where('id', $old)->exists())->toBeFalse()
        ->and(DB::table('agent_conversation_messages')->where('conversation_id', $old)->count())->toBe(0)
        ->and(ChatMessageRun::query()->whereKey($run->id)->exists())->toBeFalse();
});

test('keeps recent conversations', function () {
    config(['assistant.chat.retention_days' => 30]);
    $this->freezeSecond();

    $user = User::factory()->editor()->create();
    $boundary = chatConversation($user, now()->subDays(30));
    chatMessage($boundary, $user, now()->subDays(30));
    $recent = chatConversation($user, now()->subDay());
    chatMessage($recent, $user, now()->subDay());
    $run = ChatMessageRun::factory()->create([
        'conversation_id' => $recent,
        'user_id' => $user->id,
    ]);

    $this->artisan('assistant:prune-conversations')
        ->expectsOutputToContain('Deleted 0 assistant conversations')
        ->assertSuccessful();

    expect(DB::table('agent_conversations')->count())->toBe(2)
        ->and(DB::table('agent_conversation_messages')->count())->toBe(2)
        ->and(ChatMessageRun::query()->whereKey($run->id)->exists())->toBeTrue();
});

test('chat feature is unavailable without the redis queue', function () {
    config(['queue.default' => 'redis']);

    expect(AssistantFeature::Chat->isAvailable())->toBeTrue();

    config(['queue.default' => 'sync']);

    expect(AssistantFeature::Chat->isAvailable())->toBeFalse()
        ->and(AssistantFeature::SeoMeta->isAvailable())->toBeTrue();
});

test('migration rolls back', function () {
    $paths = [
        'database/migrations/2026_12_19_100000_create_agent_conversations_table.php',
        'database/migrations/2026_12_19_100001_create_chat_message_runs_table.php',
    ];

    $this->artisan('migrate:rollback', ['--path' => $paths, '--force' => true])->assertSuccessful();

    expect(Schema::hasTable('agent_conversations'))->toBeFalse()
        ->and(Schema::hasTable('agent_conversation_messages'))->toBeFalse()
        ->and(Schema::hasTable('chat_message_runs'))->toBeFalse();

    $this->artisan('migrate', ['--path' => $paths, '--force' => true])->assertSuccessful();

    expect(Schema::hasTable('agent_conversations'))->toBeTrue()
        ->and(Schema::hasTable('agent_conversation_messages'))->toBeTrue()
        ->and(Schema::hasTable('chat_message_runs'))->toBeTrue();
});

test('the command is scheduled daily on one server without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'assistant:prune-conversations'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 0 * * *')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});
