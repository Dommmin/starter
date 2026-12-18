<?php

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use App\Actions\Assistant\Exceptions\AssistantUnavailable;
use App\Actions\Assistant\SendChatMessage;
use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Ai\Tools\Chat\ListContentTool;
use App\Ai\Tools\Chat\SaveArticleDraftTool;
use App\Ai\Tools\Chat\SaveFaqDraftTool;
use App\Ai\Tools\Chat\SaveHomeSectionDraftTool;
use App\Ai\Tools\Chat\SaveMenuItemDraftTool;
use App\Ai\Tools\Chat\SavePageDraftTool;
use App\Ai\Tools\Chat\SaveServiceDraftTool;
use App\Ai\Tools\Chat\ShowContentTool;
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
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\TextResponse;

beforeEach(function () {
    config([
        'assistant.enabled' => true,
        'assistant.features.chat' => true,
        'assistant.monthly_token_budget' => 10_000,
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
        SavePageDraftTool::class,
        SaveArticleDraftTool::class,
        SaveServiceDraftTool::class,
        SaveFaqDraftTool::class,
        SaveHomeSectionDraftTool::class,
        SaveMenuItemDraftTool::class,
    ])->sort()->values()->all());
});
