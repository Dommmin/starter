<?php

namespace App\Jobs;

use App\Actions\Assistant\Exceptions\AssistantBudgetExceeded;
use App\Actions\Audit\RecordAuditEvent;
use App\Ai\Agents\SiteBuilderAgent;
use App\Ai\Tools\Chat\ChatToolContext;
use App\Enums\AssistantFeature;
use App\Enums\AuditAction;
use App\Enums\ChatRunStatus;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\Page;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Assistant\TokenBudget;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\AiException;
use Throwable;

/**
 * Answer one chat message with the site builder agent and record the state
 * of the run. The author and their permissions are checked again when the
 * job runs: a message whose author lost the panel access or the right to
 * create content ends with `forbidden` and writes nothing. Only the error
 * code is stored, never the prompt or the answer; a set without entries is
 * removed.
 */
class RunChatMessage implements ShouldQueue
{
    use Queueable;

    /**
     * A message is answered once; the person sends it again if it failed.
     */
    public int $tries = 1;

    /**
     * Above `assistant.timeout`, the agent request has its own timeout.
     */
    public int $timeout;

    public function __construct(public readonly int $runId, public readonly string $prompt)
    {
        $this->timeout = (int) config('assistant.timeout') + 30;
    }

    public function handle(TokenBudget $budget, RecordAuditEvent $audit): void
    {
        $run = ChatMessageRun::query()->find($this->runId);

        if ($run === null) {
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

        try {
            $budget->ensureAvailable();

            $response = SiteBuilderAgent::make(context: new ChatToolContext($user, $set, app(LocalizationConfig::class)->getPublicDefault()))
                ->continue($run->conversation_id, as: $user)
                ->prompt($this->prompt);

            $tokens = $response->usage->inputTokens + $response->usage->outputTokens;

            $budget->record($tokens);

            $audit->handle(AuditAction::AssistantSuggested, $run, $user, [
                'feature' => RecordAuditEvent::change(null, AssistantFeature::Chat->value),
                'model' => RecordAuditEvent::change(null, $response->meta->model),
                'tokens' => RecordAuditEvent::change(null, $tokens),
            ]);

            $this->finish($run, $set, ChatRunStatus::Done);
        } catch (AssistantBudgetExceeded) {
            $this->finish($run, $set, ChatRunStatus::Failed, 'budget');
        } catch (AiException $exception) {
            Log::warning('Assistant chat request failed.', [
                'feature' => AssistantFeature::Chat->value,
                'exception' => $exception::class,
            ]);

            $this->finish($run, $set, ChatRunStatus::Failed, 'provider');
        } catch (Throwable) {
            $this->finish($run, $set, ChatRunStatus::Failed, 'unknown');
        }
    }

    /**
     * The rule the chat routes check: panel access and the right to create a
     * page or an article.
     */
    private function mayWrite(User $user): bool
    {
        return $user->hasPermission(Permission::PanelAccess)
            && ($user->can('create', Page::class) || $user->can('create', Article::class));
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
