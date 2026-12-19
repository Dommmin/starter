<?php

namespace App\Console\Commands;

use App\Enums\ChatRunStatus;
use App\Jobs\RunChatMessage;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * A chat run whose job was lost (Redis restarted without persistence, no
 * assistant worker on the server) would stay queued or running for good and
 * keep its conversation and its set busy. Past the job timeout and the retry
 * window it ends as failed with `timeout`; an empty set is removed, a set
 * with drafts stays to be published or discarded.
 */
#[Signature('assistant:expire-chat-runs')]
#[Description('Mark assistant chat runs stuck in queued or running as failed')]
class ExpireChatRunsCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $cutoff = now()->subSeconds(RunChatMessage::staleAfterSeconds());
        $expired = 0;

        ChatMessageRun::query()
            ->whereIn('status', [ChatRunStatus::Queued->value, ChatRunStatus::Running->value])
            ->where('updated_at', '<', $cutoff)
            ->orderBy('id')
            ->each(function (ChatMessageRun $run) use ($cutoff, &$expired): void {
                DB::transaction(function () use ($run, $cutoff, &$expired): void {
                    $locked = ChatMessageRun::query()->lockForUpdate()->find($run->id);

                    // The job ended it in the meantime.
                    if ($locked === null
                        || ! in_array($locked->status, [ChatRunStatus::Queued, ChatRunStatus::Running], true)
                        || $locked->updated_at === null
                        || $locked->updated_at->gte($cutoff)) {
                        return;
                    }

                    $set = $locked->change_set_id === null ? null : ChangeSet::query()->find($locked->change_set_id);

                    if ($set !== null && ! $set->entries()->exists()) {
                        $set->delete();
                    }

                    $locked->forceFill(['status' => ChatRunStatus::Failed, 'error' => 'timeout'])->save();
                    $expired++;
                });
            });

        $this->info(sprintf('Expired %d assistant chat runs.', $expired));

        return self::SUCCESS;
    }
}
