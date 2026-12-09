<?php

namespace App\Services\Seo;

use App\Data\Admin\Quality\SeoAuditData;
use App\Data\Admin\Quality\SeoAuditIssueData;
use App\Enums\SeoAuditStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The latest site audit of the panel. Kept in the cache only: it can always
 * be run again, so nothing depends on it surviving.
 */
class SeoAuditStore
{
    private const string KEY = 'seo-audit:v1';

    /** Issues kept and shown; errors come first. */
    public const int LIMIT = 200;

    /** A run that has not reported back by then is treated as failed. */
    private const int STALE_AFTER_MINUTES = 10;

    public function markRunning(): void
    {
        $this->put(SeoAuditStatus::Running, 0, []);
    }

    public function markFailed(): void
    {
        $this->put(SeoAuditStatus::Failed, 0, []);
    }

    /**
     * @param  list<array{severity: string, url: string, check: string, detail: string}>  $issues
     */
    public function markFinished(int $pages, array $issues): void
    {
        $this->put(SeoAuditStatus::Finished, $pages, $issues);
    }

    public function latest(): ?SeoAuditData
    {
        /** @var array{status: string, at: string, pages: int, total: int, issues: list<array{severity: string, url: string, check: string, detail: string}>}|null $stored */
        $stored = Cache::get(self::KEY);

        if ($stored === null) {
            return null;
        }

        $status = SeoAuditStatus::from($stored['status']);

        if ($status === SeoAuditStatus::Running && Carbon::parse($stored['at'])->addMinutes(self::STALE_AFTER_MINUTES)->isPast()) {
            $status = SeoAuditStatus::Failed;
        }

        return new SeoAuditData(
            status: $status,
            checkedAt: $stored['at'],
            pages: $stored['pages'],
            total: $stored['total'],
            issues: array_map(
                fn (array $issue): SeoAuditIssueData => new SeoAuditIssueData(
                    severity: $issue['severity'],
                    check: $issue['check'],
                    url: $issue['url'],
                    detail: $issue['detail'],
                ),
                $stored['issues'],
            ),
        );
    }

    /**
     * @param  list<array{severity: string, url: string, check: string, detail: string}>  $issues
     */
    private function put(SeoAuditStatus $status, int $pages, array $issues): void
    {
        usort($issues, fn (array $a, array $b): int => ($a['severity'] === 'error' ? 0 : 1) <=> ($b['severity'] === 'error' ? 0 : 1));

        Cache::forever(self::KEY, [
            'status' => $status->value,
            'at' => now()->toIso8601String(),
            'pages' => $pages,
            'total' => count($issues),
            'issues' => array_slice($issues, 0, self::LIMIT),
        ]);
    }
}
