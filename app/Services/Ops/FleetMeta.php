<?php

namespace App\Services\Ops;

use Illuminate\Support\Facades\Cache;

/**
 * What a fleet poller may learn about one deployment from /health/ready when
 * it presents the health token: which client and release run, which versions,
 * and how fresh the backup and the scheduler are. Plain values only; never a
 * hostname, a path, a config value or an exception message. A value that is
 * not known is null.
 */
class FleetMeta
{
    public function __construct(private readonly BackupStatus $backup) {}

    /**
     * @return array{
     *     client: string|null,
     *     release: string|null,
     *     starter_version: string|null,
     *     php: string,
     *     laravel: string,
     *     backup_age_hours: float|null,
     *     scheduler_heartbeat_age_seconds: int|null,
     *     disk_free_percent: int|null,
     * }
     */
    public function toArray(): array
    {
        return [
            'client' => ClientIdentity::id(),
            'release' => ClientIdentity::release(config('ops.release'), base_path('RELEASE')),
            'starter_version' => ClientIdentity::starterVersion(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'backup_age_hours' => $this->backupAgeHours(),
            'scheduler_heartbeat_age_seconds' => $this->heartbeatAgeSeconds(),
            'disk_free_percent' => $this->diskFreePercent(),
        ];
    }

    private function backupAgeHours(): ?float
    {
        $completedAt = $this->backup->completedAt();

        return $completedAt === null
            ? null
            : round($completedAt->diffInMinutes(now(), absolute: true) / 60, 1);
    }

    private function heartbeatAgeSeconds(): ?int
    {
        $timestamp = Cache::get((string) config('ops.heartbeat.cache_key'));

        return is_numeric($timestamp) ? max(0, now()->getTimestamp() - (int) $timestamp) : null;
    }

    private function diskFreePercent(): ?int
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return is_float($free) && is_float($total) && $total > 0
            ? (int) round($free / $total * 100)
            : null;
    }
}
