<?php

namespace App\Console\Commands;

use App\Models\ChangeEntry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('change-log:prune')]
#[Description('Clear the snapshots of change log entries older than the configured retention period')]
class PruneChangeLogCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $retentionDays = (int) config('audit.change_log_retention_days');

        if ($retentionDays < 1) {
            $this->error('The change log retention period (audit.change_log_retention_days) must be at least 1 day.');

            return self::INVALID;
        }

        // Only the snapshots go; the entry itself, its record and its
        // operation stay, so the journal still shows what was changed.
        $pruned = ChangeEntry::query()
            ->whereNull('pruned_at')
            ->where('created_at', '<', now()->subDays($retentionDays))
            ->update([
                'before' => null,
                'after' => null,
                'pruned_at' => now(),
            ]);

        $this->info(sprintf('Pruned %d change log entries older than %d days.', $pruned, $retentionDays));

        return self::SUCCESS;
    }
}
