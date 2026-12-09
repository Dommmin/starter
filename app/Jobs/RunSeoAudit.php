<?php

namespace App\Jobs;

use App\Actions\Seo\AuditSite;
use App\Services\Seo\SeoAuditStore;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Crawl this site (APP_URL only, never an address from a request) and keep
 * the report for the panel. Reads only, so running it again is harmless; a
 * failed run is not retried, the editor starts it again.
 */
class RunSeoAudit implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Keeps a run of the panel within the job timeout. */
    public const int MAX_PAGES = 60;

    public int $tries = 1;

    /** Below the `retry_after` (90 s) of the default queue connection. */
    public int $timeout = 80;

    public bool $failOnTimeout = true;

    public int $uniqueFor = 600;

    public function handle(AuditSite $audit, SeoAuditStore $store): void
    {
        $report = $audit->handle(rtrim((string) config('app.url'), '/'), self::MAX_PAGES);

        $store->markFinished($report['pages'], $report['issues']);
    }

    public function failed(): void
    {
        app(SeoAuditStore::class)->markFailed();
    }
}
