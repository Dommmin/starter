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
use App\Services\Ops\BackupStatus;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Collects the numbers of the weekly client report. Counts and public paths
 * only: no names, addresses or message bodies of visitors.
 */
class BuildWeeklyReport
{
    private const int TOP_NOT_FOUND = 5;

    private const int TOP_BLOCKERS = 5;

    public function __construct(
        private readonly BackupStatus $backup,
        private readonly AuditSite $auditSite,
    ) {}

    /**
     * @return array{
     *     since: CarbonImmutable,
     *     until: CarbonImmutable,
     *     contact: array{received: int, failed: int},
     *     newsletter: array{new: int, active: int}|null,
     *     comments: array{pending: int}|null,
     *     not_found: array{paths: int, top: list<array{path: string, hits: int}>},
     *     backup: array{state: string, age_hours: int|null},
     *     seo: array{pages: int, blockers: int, warnings: int, top: list<array{url: string, detail: string}>}|null,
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
            'seo' => $this->seo(),
        ];
    }

    /**
     * @return array{paths: int, top: list<array{path: string, hits: int}>}
     */
    private function notFound(CarbonImmutable $since): array
    {
        $recent = NotFoundLog::query()->where('last_seen_at', '>=', $since);

        return [
            'paths' => (clone $recent)->count(),
            'top' => array_values((clone $recent)->orderByDesc('hits')->limit(self::TOP_NOT_FOUND)->get()
                ->map(fn (NotFoundLog $log): array => ['path' => $log->path, 'hits' => $log->hits])
                ->all()),
        ];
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
}
