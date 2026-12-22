<?php

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use App\Actions\Assistant\Exceptions\AssistantUnavailable;
use App\Actions\Assistant\SendChatMessage;
use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\GetPlaybookTool;
use App\Ai\Tools\Chat\ListContentTool;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveFaqDraftTool;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Ai\Tools\Chat\SaveSiteSettingsDraftTool;
use App\Ai\Tools\Chat\ShowContentTool;
use App\Ai\Tools\Chat\ShowSiteTool;
use App\Enums\AuditAction;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\ChatRunStatus;
use App\Enums\UserRole;
use App\Jobs\RunChatMessage;
use App\Models\AuditLog;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\Page;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;

beforeEach(function () {
    config([
        'assistant.enabled' => true,
        'assistant.features.chat' => true,
        'assistant.monthly_token_budget' => 10_000,
        'assistant.chat.reserve_tokens' => 6_000,
        'queue.default' => 'redis',
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
    ]);
    Queue::fake();
});

/**
 * One answer of the faked model, with the token usage and the model name the
 * audit entry is made of.
 */
function chatAnswer(string $text, int $inputTokens = 120, int $outputTokens = 30): TextResponse
{
    return new TextResponse($text, new TextUsage($inputTokens, $outputTokens), new Meta('anthropic', 'claude-haiku-5-5'));
}

function sendChatMessage(User $user, string $prompt, ?string $conversationId = null): ChatMessageRun
{
    return app(SendChatMessage::class)->handle($user, $conversationId, $prompt);
}

function runChatMessageJob(ChatMessageRun $run, string $prompt): void
{
    app()->call([new RunChatMessage($run->id, $prompt), 'handle']);
}

test('sending a message opens a change set and queues the run of a new conversation', function () {
    $user = User::factory()->editor()->create();

    $run = sendChatMessage($user, 'Dodaj stronę z kontaktem');

    $conversation = DB::table('agent_conversations')->where('id', $run->conversation_id)->first();
    $set = ChangeSet::query()->findOrFail($run->change_set_id);

    expect($run->status)->toBe(ChatRunStatus::Queued)
        ->and($run->user_id)->toBe($user->id)
        ->and($run->error)->toBeNull()
        ->and($set->source)->toBe(ChangeSetSource::Assistant)
        ->and($set->status)->toBe(ChangeSetStatus::Open)
        ->and($set->user_id)->toBe($user->id)
        ->and($set->conversation_id)->toBe($run->conversation_id)
        ->and($conversation->participant_type)->toBe($user->getMorphClass())
        ->and($conversation->participant_id)->toEqual($user->id)
        ->and($conversation->title)->toBe('Dodaj stronę z kontaktem');

    Queue::assertPushed(RunChatMessage::class, fn (RunChatMessage $job): bool => $job->runId === $run->id);
});

test('the conversation is titled with the beginning of the first message', function () {
    $user = User::factory()->editor()->create();
    $prompt = str_repeat('a', 80);

    $run = sendChatMessage($user, $prompt);

    expect(DB::table('agent_conversations')->where('id', $run->conversation_id)->value('title'))
        ->toBe(str_repeat('a', 60));
});

test('a second message in the same conversation waits for the answer', function () {
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Pierwsza wiadomość');

    try {
        sendChatMessage($user, 'Druga wiadomość', $run->conversation_id);
        $this->fail('The second message was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->validator->errors()->first())->toContain('Poczekaj na odpowiedź');
    }

    expect(ChatMessageRun::query()->count())->toBe(1)
        ->and(ChangeSet::query()->count())->toBe(1);
});

test('a message whose job cannot be queued ends as failed and frees the conversation', function () {
    $user = User::factory()->editor()->create();

    // Redis is down: pushing the job throws.
    Queue::swap(new class(app()) extends QueueFake
    {
        public function push($job, $data = '', $queue = null)
        {
            throw new RuntimeException('Connection refused');
        }
    });

    $run = sendChatMessage($user, 'Pierwsza wiadomość');

    expect($run->fresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->fresh()->error)->toBe('unknown')
        ->and(ChangeSet::query()->find($run->change_set_id))->toBeNull();

    Queue::fake();

    $next = sendChatMessage($user, 'Druga wiadomość', $run->conversation_id);

    expect($next->status)->toBe(ChatRunStatus::Queued);
    Queue::assertPushed(RunChatMessage::class, 1);
});

test('the conversation of another user is refused before anything is created', function () {
    $author = User::factory()->editor()->create();
    $other = User::factory()->editor()->create();
    $run = sendChatMessage($author, 'Wiadomość autora');

    expect(fn () => sendChatMessage($other, 'Cudza rozmowa', $run->conversation_id))
        ->toThrow(AuthorizationException::class);

    expect(ChatMessageRun::query()->count())->toBe(1)
        ->and(ChangeSet::query()->count())->toBe(1)
        ->and(DB::table('agent_conversations')->count())->toBe(1);
});

test('no message is accepted while the chat is unavailable', function (array $config) {
    config($config);
    $user = User::factory()->editor()->create();

    expect(fn () => sendChatMessage($user, 'Wiadomość'))->toThrow(AssistantUnavailable::class);

    expect(ChatMessageRun::query()->count())->toBe(0)
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(0);
})->with([
    'assistant disabled' => [['assistant.enabled' => false]],
    'feature disabled' => [['assistant.features.chat' => false]],
    'no api key' => [['ai.providers.anthropic.key' => null]],
    'no queue' => [['queue.default' => 'sync']],
]);

test('the job answers the message, audits the tokens and removes the empty set', function () {
    SiteBuilderAgent::fake([chatAnswer('Zapisano szkic strony.')])->preventStrayPrompts();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Dodaj stronę z kontaktem');

    runChatMessageJob($run, 'Dodaj stronę z kontaktem');

    expect($run->refresh()->status)->toBe(ChatRunStatus::Done)
        ->and($run->error)->toBeNull()
        ->and($run->change_set_id)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(Cache::get('assistant:tokens:'.now()->format('Y-m')))->toBe(150);

    $entry = AuditLog::query()->sole();
    expect($entry->action)->toBe(AuditAction::AssistantSuggested)
        ->and($entry->actor_id)->toBe($user->id)
        ->and($entry->subject_type)->toBe($run->getMorphClass())
        ->and($entry->subject_id)->toBe($run->id)
        // toEqual: MySQL JSON does not keep the key order.
        ->and($entry->changes)->toEqual([
            'feature' => ['old' => null, 'new' => 'chat'],
            'model' => ['old' => null, 'new' => 'claude-haiku-5-5'],
            'tokens' => ['old' => null, 'new' => 150],
        ])
        ->and(json_encode($entry->changes))->not->toContain('kontaktem');

    // The prompt and the answer live in the conversation tables only.
    expect(DB::table('agent_conversation_messages')->where('conversation_id', $run->conversation_id)->count())->toBe(2);
});

test('a used up budget stops the run before the model is called', function () {
    SiteBuilderAgent::fake()->preventStrayPrompts();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Dodaj stronę');
    Cache::put('assistant:tokens:'.now()->format('Y-m'), 10_000);

    runChatMessageJob($run, 'Dodaj stronę');

    SiteBuilderAgent::assertNeverPrompted();
    expect($run->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->error)->toBe('budget')
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('a message sent with a used up budget is refused without a run', function () {
    Cache::put('assistant:tokens:'.now()->format('Y-m'), 10_000);
    $user = User::factory()->editor()->create();

    expect(fn () => sendChatMessage($user, 'Dodaj stronę'))->toThrow(AssistantBudgetExceeded::class);

    expect(ChatMessageRun::query()->count())->toBe(0)
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(DB::table('agent_conversations')->count())->toBe(0);
    Queue::assertNothingPushed();
});

test('a message whose author lost the permission fails without any write', function () {
    SiteBuilderAgent::fake()->preventStrayPrompts();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Zmień tytuł strony');
    $user->syncRoles([UserRole::Viewer->value]);

    runChatMessageJob($run, 'Zmień tytuł strony');

    SiteBuilderAgent::assertNeverPrompted();
    expect($run->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->error)->toBe('forbidden')
        ->and(ChangeEntry::query()->count())->toBe(0)
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('a provider failure ends the run with an error code and no audit entry', function () {
    SiteBuilderAgent::fake(fn () => throw new ProviderOverloadedException('Overloaded.'));
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Dodaj stronę');

    runChatMessageJob($run, 'Dodaj stronę');

    SiteBuilderAgent::assertPromptedTimes(1);
    expect($run->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->error)->toBe('provider')
        ->and(ChangeSet::query()->count())->toBe(0)
        ->and(AuditLog::query()->count())->toBe(0);
});

test('the agent offers only the chat tools of the allowlist', function () {
    $user = User::factory()->editor()->create();
    $agent = new SiteBuilderAgent(new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en'));

    $tools = collect($agent->tools())
        ->map(fn (object $tool): string => $tool::class)
        ->sort()
        ->values()
        ->all();

    expect($tools)->toBe(collect([
        ListContentTool::class,
        ShowContentTool::class,
        ShowSiteTool::class,
        GetPlaybookTool::class,
        SavePageDraftTool::class,
        SaveArticleDraftTool::class,
        SaveServiceDraftTool::class,
        SaveFaqDraftTool::class,
        SaveHomeSectionDraftTool::class,
        SaveMenuItemDraftTool::class,
        SaveSiteSettingsDraftTool::class,
    ])->sort()->values()->all());
});

test('the chat job runs on its own connection and queue, below the retry window', function () {
    $job = new RunChatMessage(1, 'Wiadomość');

    expect($job->connection)->toBe('redis-assistant')
        ->and($job->queue)->toBe('assistant')
        ->and($job->tries)->toBe(1)
        ->and($job->timeout)->toBe(600)
        ->and($job->failOnTimeout)->toBeTrue()
        ->and(config('queue.connections.redis-assistant.queue'))->toBe('assistant')
        ->and($job->timeout)->toBeLessThan((int) config('queue.connections.redis-assistant.retry_after'));

    expect(config('horizon.defaults.supervisor-assistant'))->toMatchArray([
        'connection' => 'redis-assistant',
        'queue' => ['assistant'],
        'maxProcesses' => 2,
        'tries' => 1,
        'timeout' => 630,
    ]);

    foreach (['production', 'staging', 'local'] as $environment) {
        expect(config('horizon.environments.'.$environment))->toHaveKey('supervisor-assistant');
    }
});

test('the step budget of the agent comes from the config only', function () {
    config(['assistant.chat.max_steps' => 7]);
    $user = User::factory()->editor()->create();
    $agent = new SiteBuilderAgent(new ChatToolContext($user, ChangeSet::factory()->create(['user_id' => $user->id]), 'en'));

    expect(TextGenerationOptions::forAgent($agent)->maxSteps)->toBe(7);
});

test('a tool call of the message writes its draft into the set of the message', function () {
    SiteBuilderAgent::fake([
        new ToolCall('call_1', 'SavePageDraftTool', ['title' => 'Kontakt', 'slug' => 'kontakt']),
        chatAnswer('Zapisano szkic strony.'),
    ])->preventStrayPrompts();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Dodaj stronę z kontaktem');

    runChatMessageJob($run, 'Dodaj stronę z kontaktem');

    $set = ChangeSet::query()->sole();

    expect($run->refresh()->status)->toBe(ChatRunStatus::Done)
        ->and($run->change_set_id)->toBe($set->id)
        ->and($set->entries()->count())->toBe(1)
        ->and(ChangeEntry::query()->count())->toBe(1)
        ->and(Page::query()->count())->toBe(1);
});

test('the reservation of a failed run stays and stops the next run before the model', function () {
    SiteBuilderAgent::fake(fn () => throw new ProviderOverloadedException('Overloaded.'));
    $user = User::factory()->editor()->create();
    $first = sendChatMessage($user, 'Pierwsza wiadomość');

    runChatMessageJob($first, 'Pierwsza wiadomość');

    expect($first->refresh()->error)->toBe('provider')
        // The run used no tokens, so the whole reservation stays counted.
        ->and(Cache::get('assistant:tokens:'.now()->format('Y-m')))->toBe(6_000);

    SiteBuilderAgent::fake()->preventStrayPrompts();
    $second = sendChatMessage($user, 'Druga wiadomość');

    runChatMessageJob($second, 'Druga wiadomość');

    // Only the first run reached the model.
    SiteBuilderAgent::assertPromptedTimes(1);
    expect($second->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($second->error)->toBe('budget')
        ->and(Cache::get('assistant:tokens:'.now()->format('Y-m')))->toBe(6_000);
});

test('an unexpected failure is logged with the exception class only', function () {
    SiteBuilderAgent::fake(fn () => throw new RuntimeException('Treść wiadomości użytkownika'));
    Log::spy();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Wiadomość');

    runChatMessageJob($run, 'Wiadomość');

    expect($run->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->error)->toBe('unknown');

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'Chat message run failed.'
            && ($context['exception'] ?? null) === RuntimeException::class
            && ($context['run'] ?? null) === $run->id
            && ! str_contains(json_encode($context), 'Treść wiadomości'));
});

test('a run killed by the worker ends as failed and frees the conversation', function (Throwable $exception, string $error) {
    Log::spy();
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Wiadomość');
    $run->forceFill(['status' => ChatRunStatus::Running])->save();

    (new RunChatMessage($run->id, 'Wiadomość'))->failed($exception);

    expect($run->refresh()->status)->toBe(ChatRunStatus::Failed)
        ->and($run->error)->toBe($error)
        ->and($run->change_set_id)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(0);

    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'Chat message run failed.'
            && ($context['exception'] ?? null) === $exception::class
            && ! str_contains(json_encode($context), 'Treść wiadomości'));

    // The conversation accepts a message again.
    expect(fn () => sendChatMessage($user, 'Kolejna wiadomość', $run->conversation_id))->not->toThrow(ValidationException::class);
})->with([
    'worker error' => [fn (): Throwable => new RuntimeException('Treść wiadomości użytkownika'), 'unknown'],
    'worker timeout' => [fn (): Throwable => new TimeoutExceededException('Treść wiadomości użytkownika'), 'timeout'],
]);

test('a finished run is not changed by the worker failure handler', function () {
    $user = User::factory()->editor()->create();
    $run = sendChatMessage($user, 'Wiadomość');
    $run->forceFill(['status' => ChatRunStatus::Done])->save();

    (new RunChatMessage($run->id, 'Wiadomość'))->failed(new RuntimeException('Treść wiadomości użytkownika'));

    expect($run->refresh()->status)->toBe(ChatRunStatus::Done)
        ->and($run->error)->toBeNull()
        ->and(ChangeSet::query()->count())->toBe(1);
});
