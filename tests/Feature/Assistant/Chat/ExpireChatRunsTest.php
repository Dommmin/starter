<?php

use App\Enums\ChatRunStatus;
use App\Jobs\RunChatMessage;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;

/**
 * A run of a message that was left in the given state some seconds ago.
 */
function staleChatRun(ChatRunStatus $status, int $secondsAgo, bool $withEntry = false): ChatMessageRun
{
    $user = User::factory()->editor()->create();
    $set = ChangeSet::factory()->create(['user_id' => $user->id]);

    if ($withEntry) {
        ChangeEntry::factory()->create(['change_set_id' => $set->id]);
    }

    $run = ChatMessageRun::factory()->create([
        'user_id' => $user->id,
        'change_set_id' => $set->id,
        'status' => $status,
    ]);

    ChatMessageRun::query()->whereKey($run->id)->update(['updated_at' => now()->subSeconds($secondsAgo)]);

    return $run->fresh();
}

test('the stale window covers the job timeout and the retry window of the assistant queue', function () {
    config(['queue.connections.redis-assistant.retry_after' => 660]);

    expect(RunChatMessage::staleAfterSeconds())->toBeGreaterThan((new RunChatMessage(1, 'x'))->timeout)
        ->and(RunChatMessage::staleAfterSeconds())->toBeGreaterThan(660);

    config(['queue.connections.redis-assistant.retry_after' => 1200]);

    expect(RunChatMessage::staleAfterSeconds())->toBeGreaterThan(1200);
});

test('runs stuck in queued or running past the window end as failed with a timeout', function () {
    $window = RunChatMessage::staleAfterSeconds();

    $queued = staleChatRun(ChatRunStatus::Queued, $window + 60);
    $running = staleChatRun(ChatRunStatus::Running, $window + 60, withEntry: true);
    $fresh = staleChatRun(ChatRunStatus::Running, $window - 60);
    $done = staleChatRun(ChatRunStatus::Done, $window + 60, withEntry: true);

    $this->artisan('assistant:expire-chat-runs')->assertSuccessful();

    expect($queued->fresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($queued->fresh()->error)->toBe('timeout')
        // The empty set of the lost message is removed, as after any failure.
        ->and(ChangeSet::query()->find($queued->change_set_id))->toBeNull()
        ->and($running->fresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($running->fresh()->error)->toBe('timeout')
        // A set with drafts stays, free to be published or discarded.
        ->and(ChangeSet::query()->find($running->change_set_id))->not->toBeNull()
        ->and($fresh->fresh()->status)->toBe(ChatRunStatus::Running)
        ->and($done->fresh()->status)->toBe(ChatRunStatus::Done)
        ->and($done->fresh()->error)->toBeNull();
});

test('a job that reaches the worker after its run expired writes nothing', function () {
    $run = staleChatRun(ChatRunStatus::Queued, RunChatMessage::staleAfterSeconds() + 60, withEntry: true);

    $this->artisan('assistant:expire-chat-runs')->assertSuccessful();

    app()->call([new RunChatMessage($run->id, 'Synthetic prompt'), 'handle']);

    expect($run->fresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->fresh()->error)->toBe('timeout');
});

test('the expiry is scheduled every five minutes on one server without overlapping', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'assistant:expire-chat-runs'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *')
        ->and($event->onOneServer)->toBeTrue()
        ->and($event->withoutOverlapping)->toBeTrue();
});

test('the prompt travels encrypted and failed jobs are pruned after the chat retention', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-failed'));

    expect(new RunChatMessage(1, 'Synthetic prompt'))->toBeInstanceOf(ShouldBeEncrypted::class)
        ->and($event)->not->toBeNull()
        ->and((string) $event->command)->toContain('--hours='.((int) config('assistant.chat.retention_days') * 24))
        ->and((string) $event->command)->toContain('--hours=720')
        ->and($event->expression)->toBe('0 0 * * *')
        ->and($event->onOneServer)->toBeTrue();
});
