<?php

namespace App\Jobs;

use App\Actions\Audit\RecordAuditEvent;
use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Enums\AssistantFeature;
use App\Enums\AuditAction;
use App\Enums\ChatRunStatus;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Assistant\TokenBudget;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\AiException;
use Throwable;

/**
 * Answer one chat message with the site builder agent and record the state
 * of the run. The author and their permissions are checked again when the
 * job runs: a message whose author lost the panel access or the right to
 * create content ends with forbidden and writes nothing. Only the error
 * code is stored, never the prompt or the answer; a set without entries is
 * removed. The payload is encrypted: the prompt it carries is unreadable in
 * Redis, Horizon and failed_jobs.
 */
class RunChatMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /**
     * A message is answered once; the person sends it again if it failed.
     */
    public int $tries = 1;

    /**
     * A message may take up to assistant.chat.max_steps provider requests
     * of assistant.timeout seconds each, so the job needs far more than one
     * request timeout. Below the supervisor timeout (630 s) and the Redis
     * retry_after (ASSISTANT_QUEUE_RETRY_AFTER, 660 s) of the assistant
     * connection; see config/horizon.php.
     */
    public int $timeout = 600;

    public bool $failOnTimeout = true;

    /**
     * Seconds added to the retry window before a run that never ended is
     * treated as lost: one interval of assistant:expire-chat-runs.
     */
    public const int STALE_MARGIN_SECONDS = 300;

    public function __construct(public readonly int $runId, public readonly string $prompt)
    {
        // Its own connection and queue: a long chat run must not change the
        // retry window of the application jobs (Ruling T1).
        $this->connection = 'redis-assistant';
        $this->queue = 'assistant';
    }

    public function handle(TokenBudget $budget, RecordAuditEvent $audit): void
    {
        $run = ChatMessageRun::query()->find($this->runId);

        // A run that is no longer queued was expired as lost
        // (assistant:expire-chat-runs): its job must not write any more.
        if ($run === null || $run->status !== ChatRunStatus::Queued) {
            return;
        }

        // The author and the set are read again: the person may have lost a
        // permission and the set may be gone since the message was sent.
        $user = User::query()->find($run->user_id);
        $set = $run->change_set_id === null ? null : ChangeSet::query()->find($run->change_set_id);

        if ($user === null || $set === null || ! $this->mayWrite($user)) {
            $this->finish($run, $set, ChatRunStatus::Failed, 'forbidden');

            return;
        }

        if (! AssistantFeature::Chat->isAvailable()) {
            $this->finish($run, $set, ChatRunStatus::Failed, 'provider');

            return;
        }

        $run->forceFill(['status' => ChatRunStatus::Running])->save();

        // The tokens of the run are reserved before the model is called, so
        // messages answered at the same moment cannot spend more than the
        // monthly budget together.
        $reserved = (int) config('assistant.chat.reserve_tokens');

        if (! $budget->reserve($reserved)) {
            $this->finish($run, $set, ChatRunStatus::Failed, 'budget');

            return;
        }

        $tokens = null;

        try {
            $response = SiteBuilderAgent::make(context: new ChatToolContext($user, $set, app(LocalizationConfig::class)->getPublicDefault()))
                ->continue($run->conversation_id, as: $user)
                ->prompt($this->prompt);

            $tokens = $response->usage->inputTokens + $response->usage->outputTokens;

            $audit->handle(AuditAction::AssistantSuggested, $run, $user, [
                'feature' => RecordAuditEvent::change(null, AssistantFeature::Chat->value),
                'model' => RecordAuditEvent::change(null, $response->meta->model),
                'tokens' => RecordAuditEvent::change(null, $tokens),
            ]);

            $this->finish($run, $set, ChatRunStatus::Done);
        } catch (AiException $exception) {
            Log::warning('Assistant chat request failed.', [
                'feature' => AssistantFeature::Chat->value,
                'exception' => $exception::class,
            ]);

            $this->finish($run, $set, ChatRunStatus::Failed, 'provider');
        } catch (Throwable $exception) {
            // The class only: the message of the exception may echo content.
            Log::warning('Chat message run failed.', [
                'exception' => $exception::class,
                'run' => $this->runId,
            ]);

            $this->finish($run, $set, ChatRunStatus::Failed, 'unknown');
        } finally {
            // A run that ends without an answer keeps its reservation: the
            // attempt may have cost tokens the response never reported.
            $budget->settle($reserved, $tokens ?? $reserved);
        }
    }

    /**
     * The worker gave up on the job (timeout, memory, restart): the run must
     * not stay queued or running, or the conversation would refuse every
     * later message.
     */
    public function failed(?Throwable $exception): void
    {
        $run = ChatMessageRun::query()->find($this->runId);

        if ($run === null || ! in_array($run->status, [ChatRunStatus::Queued, ChatRunStatus::Running], true)) {
            return;
        }

        $set = $run->change_set_id === null ? null : ChangeSet::query()->find($run->change_set_id);

        Log::warning('Chat message run failed.', [
            'exception' => $exception === null ? null : $exception::class,
            'run' => $this->runId,
        ]);

        $this->finish($run, $set, ChatRunStatus::Failed, $exception instanceof TimeoutExceededException ? 'timeout' : 'unknown');
    }

    /**
     * After how many seconds without a change a queued or running run is
     * lost: no worker can still hold its job once the job timeout and the
     * retry window of the assistant connection have passed.
     */
    public static function staleAfterSeconds(): int
    {
        $timeout = (new self(0, ''))->timeout;
        $retryAfter = (int) config('queue.connections.redis-assistant.retry_after');

        return max($timeout, $retryAfter) + self::STALE_MARGIN_SECONDS;
    }

    /**
     * The rule the chat routes check: panel access and the right to create a
     * page or an article (Gate `use-assistant-chat`).
     */
    private function mayWrite(User $user): bool
    {
        return Gate::forUser($user)->allows('use-assistant-chat');
    }

    /**
     * Store the end state of the run; a set that recorded no change is
     * removed, so the panel shows nothing to publish or discard.
     */
    private function finish(ChatMessageRun $run, ?ChangeSet $set, ChatRunStatus $status, ?string $error = null): void
    {
        if ($set !== null && ! $set->entries()->exists()) {
            $set->delete();
        }

        $run->forceFill(['status' => $status, 'error' => $error])->save();
    }
}
