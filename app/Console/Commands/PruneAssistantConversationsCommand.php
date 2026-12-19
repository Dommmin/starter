<?php

namespace App\Console\Commands;

use App\Models\ChatMessageRun;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('assistant:prune-conversations')]
#[Description('Delete assistant chat conversations older than the configured retention period')]
class PruneAssistantConversationsCommand extends Command
{
    /**
     * Conversations deleted per query, to keep locks short on large tables.
     */
    private const int CHUNK_SIZE = 500;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $retentionDays = (int) config('assistant.chat.retention_days');

        if ($retentionDays < 1) {
            $this->error('The assistant chat retention period (assistant.chat.retention_days) must be at least 1 day.');

            return self::INVALID;
        }

        $conversationsTable = (string) config('ai.conversations.tables.conversations', 'agent_conversations');
        $messagesTable = (string) config('ai.conversations.tables.messages', 'agent_conversation_messages');

        $cutoff = now()->subDays($retentionDays);
        $deleted = 0;

        do {
            $ids = DB::table($conversationsTable)
                ->where('updated_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::CHUNK_SIZE)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                DB::table($messagesTable)->whereIn('conversation_id', $ids)->delete();
                ChatMessageRun::query()->whereIn('conversation_id', $ids)->delete();
                $deleted += DB::table($conversationsTable)->whereIn('id', $ids)->delete();
            }
        } while ($ids->count() === self::CHUNK_SIZE);

        $this->info(sprintf('Deleted %d assistant conversations older than %d days.', $deleted, $retentionDays));

        return self::SUCCESS;
    }
}
