<?php

namespace App\Console\Commands;

use App\Enums\SecurityEventType;
use App\Services\Ops\BackupStatus;
use App\Services\Ops\OpsAlerter;
use App\Services\Security\SecurityEvents;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ops:check-backup')]
#[Description('Alert when the last successful backup is missing or too old')]
class CheckBackupFreshnessCommand extends Command
{
    /**
     * Execute the console command.
     *
     * The status file is written by scripts/backup/backup.sh after a
     * complete, verified backup. This is a second line of defence: the
     * backup unit itself alerts on a non-zero exit (OnFailure=).
     */
    public function handle(OpsAlerter $alerter, BackupStatus $backup, SecurityEvents $events): int
    {
        if (! $backup->isConfigured()) {
            $this->components->info('Backup freshness check skipped: BACKUP_STATUS_FILE is not configured.');

            return self::SUCCESS;
        }

        $maxAgeHours = max(1, (int) config('ops.backup.max_age_hours'));
        $completedAt = $backup->completedAt();

        $failedAt = $backup->unresolvedFailureAt();

        if ($failedAt !== null) {
            $events->record(SecurityEventType::BackupFailed, ['failed_at' => $failedAt->toIso8601String()], outcome: 'failure');
            $this->components->error(sprintf('The last backup failed at %s.', $failedAt->toIso8601String()));

            return self::FAILURE;
        }

        if ($completedAt === null) {
            $alerter->critical('backup.missing', ['max_age_hours' => $maxAgeHours], dedupeKey: 'backup');
            $events->record(SecurityEventType::BackupStale, ['age_hours' => null], outcome: 'failure', alert: false);
            $this->components->error('No successful backup recorded.');

            return self::FAILURE;
        }

        $ageHours = (int) floor($completedAt->diffInMinutes(now(), absolute: true) / 60);

        if ($completedAt->lessThan(now()->subHours($maxAgeHours))) {
            $alerter->critical('backup.stale', [
                'age_hours' => $ageHours,
                'max_age_hours' => $maxAgeHours,
            ], dedupeKey: 'backup');
            $events->record(SecurityEventType::BackupStale, ['age_hours' => $ageHours], outcome: 'failure', alert: false);
            $this->components->error(sprintf('Last successful backup is %d h old (limit %d h).', $ageHours, $maxAgeHours));

            return self::FAILURE;
        }

        $this->components->info(sprintf('Last successful backup is %d h old.', $ageHours));

        return self::SUCCESS;
    }
}
