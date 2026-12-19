<?php

namespace App\Actions\Assistant;

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use App\Actions\Assistant\Exceptions\AssistantUnavailable;
use App\Enums\AssistantFeature;
use App\Enums\ChangeSetSource;
use App\Enums\ChatRunStatus;
use App\Jobs\RunChatMessage;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Support\Assistant\TokenBudget;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Models\Conversation;
use Throwable;

/**
 * Accept one chat message of the panel: check that the chat is available, that
 * the budget is left, that the conversation belongs to the author and that no
 * other message of the conversation is still being answered, then open the
 * change set of the message and queue the run of the agent. The prompt itself
 * is never stored here; it travels with the job and stays in the conversation
 * tables of laravel/ai.
 */
class SendChatMessage
{
    /**
     * Length of the conversation title made from the first message.
     */
    public const int TITLE_LENGTH = 60;

    public const string BUSY = 'Poczekaj na odpowiedź asystenta przed wysłaniem kolejnej wiadomości.';

    public function __construct(
        private readonly ChangeRecorder $recorder,
        private readonly ConversationStore $conversations,
        private readonly TokenBudget $budget,
    ) {}

    /**
     * @throws AssistantBudgetExceeded
     * @throws AssistantUnavailable
     * @throws AuthorizationException When the conversation belongs to somebody else.
     * @throws ValidationException When a message of the conversation is still running.
     */
    public function handle(User $user, ?string $conversationId, string $prompt): ChatMessageRun
    {
        if (! AssistantFeature::Chat->isAvailable()) {
            throw new AssistantUnavailable;
        }

        $this->budget->ensureAvailable();

        $conversationId = $conversationId === null
            ? $this->startConversation($user, $prompt)
            : $this->ownedConversation($user, $conversationId);

        $run = DB::transaction(function () use ($user, $conversationId): ChatMessageRun {
            $this->lockConversation($conversationId);

            if ($this->hasRunningMessage($conversationId)) {
                throw ValidationException::withMessages(['prompt' => self::BUSY]);
            }

            $set = $this->recorder->open($user, ChangeSetSource::Assistant, null, $conversationId);

            return ChatMessageRun::query()->create([
                'conversation_id' => $conversationId,
                'user_id' => $user->id,
                'change_set_id' => $set->id,
                'status' => ChatRunStatus::Queued,
                'error' => null,
            ]);
        });

        try {
            Bus::dispatch((new RunChatMessage($run->id, $prompt))->afterCommit());
        } catch (Throwable $exception) {
            // The queue is down: the run would stay queued and keep the
            // conversation and its set busy for good. The class only: the
            // message of the exception may echo the job.
            Log::warning('Chat message run could not be queued.', [
                'exception' => $exception::class,
                'run' => $run->id,
            ]);

            $this->failUnqueued($run);
        }

        return $run;
    }

    /**
     * End a run whose job never reached the queue; its set holds nothing yet.
     */
    private function failUnqueued(ChatMessageRun $run): void
    {
        DB::transaction(function () use ($run): void {
            $set = $run->change_set_id === null ? null : ChangeSet::query()->find($run->change_set_id);

            if ($set !== null && ! $set->entries()->exists()) {
                $set->delete();
            }

            $run->forceFill(['status' => ChatRunStatus::Failed, 'error' => 'unknown'])->save();
        });
    }

    /**
     * The conversation of the first message, titled with its beginning.
     */
    private function startConversation(User $user, string $prompt): string
    {
        return $this->conversations->storeConversation(
            Conversation::participantType($user),
            Conversation::participantKey($user),
            Str::limit($prompt, self::TITLE_LENGTH, ''),
        );
    }

    /**
     * The conversation of the author, or a refusal.
     *
     * @throws AuthorizationException
     */
    private function ownedConversation(User $user, string $conversationId): string
    {
        $store = $this->conversations;

        if (! $store instanceof VerifiesConversationOwnership
            || ! $store->conversationBelongsTo($conversationId, Conversation::participantType($user), Conversation::participantKey($user))) {
            throw new AuthorizationException;
        }

        return $conversationId;
    }

    /**
     * Serialize the messages of one conversation, so two requests cannot both
     * pass the check for a running message.
     */
    private function lockConversation(string $conversationId): void
    {
        DB::table('agent_conversations')->where('id', $conversationId)->lockForUpdate()->first();
    }

    private function hasRunningMessage(string $conversationId): bool
    {
        return ChatMessageRun::query()
            ->where('conversation_id', $conversationId)
            ->whereIn('status', [ChatRunStatus::Queued, ChatRunStatus::Running])
            ->exists();
    }
}
