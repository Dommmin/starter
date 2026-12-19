<?php

namespace App\Actions\Reports;

use App\Actions\Seo\AuditSite;
use App\Enums\CommentStatus;
use App\Enums\ContactMessageStatus;
use App\Enums\Module;
use App\Enums\NewsletterStatus;
use App\Models\Comment;
use App\Models\ContactMessage;
use App\Models\NewsletterSubscriber;
use App\Models\NotFoundLog;
use App\Models\PagespeedResult;
use App\Services\Ops\BackupStatus;
use App\Services\Ops\ClientIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Collects the numbers of the weekly client report. Counts and public paths
 * only: no names, addresses or message bodies of visitors.
 */
class BuildWeeklyReport
{
    private const int TOP_NOT_FOUND = 5;

    private const int TOP_BLOCKERS = 5;

    private const int TOP_PAGES = 5;

    private const int TOP_PAGESPEED = 8;

    /** Slash-separated letters, digits and `_ . ~ -`, at most 80 characters. */
    private const string PLAIN_PATH = '#^/[A-Za-z0-9/_.~-]{0,79}$#D';

    public function __construct(
        private readonly BackupStatus $backup,
        private readonly AuditSite $auditSite,
    ) {}

    /**
     * @return array{
     *     since: CarbonImmutable,
     *     until: CarbonImmutable,
     *     contact: array{received: int, failed: int, channels: array<string, int>, pages: list<array{path: string, count: int}>},
     *     newsletter: array{new: int, active: int}|null,
     *     comments: array{pending: int}|null,
     *     not_found: array{paths: int, top: list<array{path: string, hits: int}>},
     *     backup: array{state: string, age_hours: int|null},
     *     operations: array{release: string|null, starter_version: string|null, failed_jobs: int|null},
     *     seo: array{pages: int, blockers: int, warnings: int, top: list<array{url: string, detail: string}>}|null,
     *     pagespeed: list<array{url: string, strategy: string, score: int|null, lcp: float|null, cls: float|null}>,
     * }
     */
    public function handle(?CarbonImmutable $until = null): array
    {
        $until ??= CarbonImmutable::now();
        $since = $until->subDays(7);

        return [
            'since' => $since,
            'until' => $until,
            'contact' => [
                'received' => ContactMessage::query()->where('created_at', '>=', $since)->count(),
                'failed' => ContactMessage::query()->where('status', ContactMessageStatus::Failed)->count(),
                ...$this->contactSources($since),
            ],
            'newsletter' => Module::Newsletter->isEnabled() ? [
                'new' => NewsletterSubscriber::query()
                    ->where('status', NewsletterStatus::Active)
                    ->where('confirmed_at', '>=', $since)
                    ->count(),
                'active' => NewsletterSubscriber::query()->where('status', NewsletterStatus::Active)->count(),
            ] : null,
            'comments' => Module::Comments->isEnabled() ? [
                'pending' => Comment::query()->where('status', CommentStatus::Pending)->count(),
            ] : null,
            'not_found' => $this->notFound($since),
            'backup' => $this->backupState($until),
            'operations' => $this->operations($since),
            'seo' => $this->seo(),
            'pagespeed' => $this->pageSpeed($since),
        ];
    }

    /**
     * Messages per channel and the pages whose form was used most. Referrers
     * and campaign names come from the visitor, so they stay in the panel;
     * a path follows the same rule as the 404 paths.
     *
     * @return array{channels: array<string, int>, pages: list<array{path: string, count: int}>}
     */
    private function contactSources(CarbonImmutable $since): array
    {
        $channels = [];
        $pages = [];

        $recent = ContactMessage::query()
            ->where('created_at', '>=', $since)
            ->select(['id', 'source_page', 'source_referrer', 'source_utm_source', 'source_utm_medium', 'source_utm_campaign']);

        foreach ($recent->lazyById() as $message) {
            $channel = $message->sourceChannel();

            if ($channel !== null) {
                $channels[$channel->value] = ($channels[$channel->value] ?? 0) + 1;
            }

            if ($message->source_page !== null && preg_match(self::PLAIN_PATH, $message->source_page) === 1) {
                $pages[$message->source_page] = ($pages[$message->source_page] ?? 0) + 1;
            }
        }

        arsort($channels);
        arsort($pages);

        $top = [];
        foreach (array_slice($pages, 0, self::TOP_PAGES, true) as $path => $count) {
            $top[] = ['path' => (string) $path, 'count' => $count];
        }

        return ['channels' => $channels, 'pages' => $top];
    }

    /**
     * Anyone can request any URL, so a path is shown only when it is a short
     * run of plain path characters. Anything else could carry text or a link
     * meant to read as part of a trusted mail, and is only counted.
     *
     * @return array{paths: int, top: list<array{path: string, hits: int}>}
     */
    private function notFound(CarbonImmutable $since): array
    {
        $recent = NotFoundLog::query()->where('last_seen_at', '>=', $since);
        $top = [];

        foreach ((clone $recent)->orderByDesc('hits')->limit(self::TOP_NOT_FOUND * 10)->get() as $log) {
            if (count($top) === self::TOP_NOT_FOUND) {
                break;
            }

            if (preg_match(self::PLAIN_PATH, $log->path) === 1) {
                $top[] = ['path' => $log->path, 'hits' => $log->hits];
            }
        }

        return ['paths' => (clone $recent)->count(), 'top' => $top];
    }

    /**
     * @return array{state: string, age_hours: int|null}
     */
    private function backupState(CarbonImmutable $now): array
    {
        if (! $this->backup->isConfigured()) {
            return ['state' => 'unknown', 'age_hours' => null];
        }

        $completedAt = $this->backup->completedAt();

        if ($completedAt === null) {
            return ['state' => 'missing', 'age_hours' => null];
        }

        $maxAgeHours = max(1, (int) config('ops.backup.max_age_hours'));

        return [
            'state' => $completedAt->lessThan($now->subHours($maxAgeHours)) ? 'stale' : 'ok',
            'age_hours' => (int) floor($completedAt->diffInMinutes($now, absolute: true) / 60),
        ];
    }

    /**
     * What is running and how the week went: the release name, the starter
     * version and the failed jobs of the week. Only values that passed the
     * ClientIdentity patterns, and a count; never a payload, exception text
     * or hostname. A value that is not known is null, not an error.
     *
     * @return array{release: string|null, starter_version: string|null, failed_jobs: int|null}
     */
    private function operations(CarbonImmutable $since): array
    {
        return [
            'release' => ClientIdentity::release(config('ops.release'), base_path('RELEASE')),
            'starter_version' => ClientIdentity::starterVersion(),
            'failed_jobs' => Schema::hasTable('failed_jobs')
                ? DB::table('failed_jobs')->where('failed_at', '>=', $since)->count()
                : null,
        ];
    }

    /**
     * @return array{pages: int, blockers: int, warnings: int, top: list<array{url: string, detail: string}>}|null
     */
    private function seo(): ?array
    {
        if (config('ops.report.seo_audit') !== true) {
            return null;
        }

        try {
            $report = $this->auditSite->handle(
                rtrim((string) config('app.url'), '/'),
                max(1, (int) config('ops.report.seo_audit_max_pages')),
            );
        } catch (Throwable) {
            return null;
        }

        $blockers = array_values(array_filter($report['issues'], fn (array $issue): bool => $issue['severity'] === 'error'));

        return [
            'pages' => $report['pages'],
            'blockers' => count($blockers),
            'warnings' => count($report['issues']) - count($blockers),
            'top' => array_map(
                fn (array $issue): array => ['url' => $issue['url'], 'detail' => $issue['detail']],
                array_slice($blockers, 0, self::TOP_BLOCKERS),
            ),
        ];
    }

    /**
     * The newest daily PageSpeed run of each monitored address and strategy.
     *
     * @return list<array{url: string, strategy: string, score: int|null, lcp: float|null, cls: float|null}>
     */
    private function pageSpeed(CarbonImmutable $since): array
    {
        $rows = PagespeedResult::query()
            ->where('checked_at', '>=', $since)
            ->orderByDesc('checked_at')
            ->get()
            ->unique(fn (PagespeedResult $result): string => $result->strategy.'|'.$result->url)
            ->take(self::TOP_PAGESPEED)
            ->map(fn (PagespeedResult $result): array => [
                'url' => $result->url,
                'strategy' => $result->strategy,
                'score' => $result->performance_score,
                'lcp' => $result->lcp_ms === null ? null : round($result->lcp_ms / 1000, 1),
                'cls' => $result->cls === null ? null : (float) $result->cls,
            ])
            ->values()
            ->all();

        return array_values($rows);
    }
}
