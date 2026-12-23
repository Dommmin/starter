<?php

use App\Actions\Assistant\ProposeTheme;
use App\Actions\Assistant\SendChatMessage;
use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Agents\ThemeProposalAgent;
use App\Enums\ChatRunStatus;
use App\Enums\PublicationStatus;
use App\Jobs\RunChatMessage;
use App\Models\ChatMessageRun;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\User;
use App\Providers\AssistantChatE2eFakeProvider;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config([
        'assistant.enabled' => true,
        'assistant.features.chat' => true,
        'queue.default' => 'redis',
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => 'synthetic-test-key',
        'assistant.chat.e2e_fake' => false,
    ]);
    Queue::fake();
});

/**
 * The seam as the application boots it: the provider registered in
 * bootstrap/providers.php, booted again with the config of the test.
 */
function bootChatFakeSeam(): void
{
    expect(app()->getLoadedProviders())->toHaveKey(AssistantChatE2eFakeProvider::class);

    (new AssistantChatE2eFakeProvider(app()))->boot();
}

/**
 * The event a worker fires before it runs a chat message.
 */
function chatJobStarts(): void
{
    // Other listeners of the event read the payload of the job.
    $job = Mockery::mock(Job::class)->shouldIgnoreMissing();
    $job->shouldReceive('resolveName')->andReturn(RunChatMessage::class);
    $job->shouldReceive('payload')->andReturn([]);

    event(new JobProcessing('redis-assistant', $job));
}

function answerWithFakeSeam(User $user, string $prompt): ChatMessageRun
{
    $run = app(SendChatMessage::class)->handle($user, null, $prompt);

    app()->call([new RunChatMessage($run->id, $prompt), 'handle']);

    return $run->refresh();
}

test('the seam stays off while its flag is off', function () {
    bootChatFakeSeam();

    expect(SiteBuilderAgent::isFaked())->toBeFalse()
        ->and(ThemeProposalAgent::isFaked())->toBeFalse();
});

test('the seam never answers a message in production', function () {
    config(['assistant.chat.e2e_fake' => true]);
    app()->detectEnvironment(fn (): string => 'production');

    bootChatFakeSeam();

    expect(SiteBuilderAgent::isFaked())->toBeFalse()
        ->and(ThemeProposalAgent::isFaked())->toBeFalse();
});

test('the seam answers every message of a worker with a draft page', function () {
    config(['assistant.chat.e2e_fake' => true]);
    bootChatFakeSeam();
    $user = User::factory()->editor()->create();

    $first = answerWithFakeSeam($user, 'Dodaj stronę o firmie');

    // The same worker picks up the next message: the sequence of the first
    // one is used up, so the message must register its own.
    chatJobStarts();
    $second = answerWithFakeSeam($user, 'Dodaj kolejną stronę');

    expect($first->status)->toBe(ChatRunStatus::Done)
        ->and($second->status)->toBe(ChatRunStatus::Done);

    expect(Page::query()->count())->toBe(2);

    $translations = PageTranslation::query()
        ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
        ->orderBy('page_id')
        ->get(['page_id', 'locale', 'title', 'slug', 'body_markdown', 'status']);

    expect($translations->pluck('title')->unique()->all())->toBe([AssistantChatE2eFakeProvider::PAGE_TITLE])
        ->and($translations->pluck('slug')->all())->toBe([
            AssistantChatE2eFakeProvider::PAGE_SLUG,
            AssistantChatE2eFakeProvider::PAGE_SLUG.'-2',
        ])
        ->and($translations->first()->body_markdown)->toBe(AssistantChatE2eFakeProvider::PAGE_BODY)
        ->and($translations->pluck('status')->unique()->map(fn ($status): string => $status->value)->all())
        ->toBe([PublicationStatus::Draft->value]);

    // The answer of the faked model is what the thread shows.
    $answers = DB::table('agent_conversation_messages')
        ->where('role', 'assistant')
        ->pluck('content')
        ->all();

    expect($answers)->toBe([AssistantChatE2eFakeProvider::ANSWER, AssistantChatE2eFakeProvider::ANSWER]);
});

test('the seam proposes a theme a client can save', function () {
    config(['assistant.chat.e2e_fake' => true, 'assistant.features.theme' => true]);
    bootChatFakeSeam();

    expect(ThemeProposalAgent::isFaked())->toBeTrue();

    $draft = app(ProposeTheme::class)->handle(User::factory()->admin()->create(), 'warm, for a bakery', 'en');

    expect($draft->name)->toBe(AssistantChatE2eFakeProvider::THEME_NAME)
        ->and($draft->settings['primary'])->toBe('#b4521e');
});
