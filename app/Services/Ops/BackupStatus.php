<?php

namespace App\Services\Ops;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads the completion time of the last successful backup from the status
 * file written by scripts/backup/backup.sh.
 */
class BackupStatus
{
    public function isConfigured(): bool
    {
        return $this->statusFile() !== null;
    }

    public function completedAt(): ?CarbonImmutable
    {
        $statusFile = $this->statusFile();

        if ($statusFile === null || ! is_file($statusFile) || ! is_readable($statusFile)) {
            return null;
        }

        try {
            return CarbonImmutable::parse(trim((string) file_get_contents($statusFile)));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Time of the last failed run when it is newer than the last success,
     * read from `last-failure` next to the status file.
     */
    public function unresolvedFailureAt(): ?CarbonImmutable
    {
        $statusFile = $this->statusFile();
        $failureFile = $statusFile === null ? null : dirname($statusFile).'/last-failure';

        if ($failureFile === null || ! is_file($failureFile) || ! is_readable($failureFile)) {
            return null;
        }

        try {
            $failedAt = CarbonImmutable::parse(trim((string) file_get_contents($failureFile)));
        } catch (Throwable) {
            return null;
        }

        $completedAt = $this->completedAt();

        return $completedAt === null || $failedAt->greaterThan($completedAt) ? $failedAt : null;
    }

    private function statusFile(): ?string
    {
        $statusFile = config('ops.backup.status_file');

        return is_string($statusFile) && $statusFile !== '' ? $statusFile : null;
    }
}
