<?php

namespace App\Actions\Admin;

use App\Data\Admin\Audit\AuditLogListItemData;
use App\Data\Admin\Dashboard\AttentionData;
use App\Data\Admin\Dashboard\DashboardOverviewData;
use App\Enums\DashboardWidget;
use App\Enums\UserRole;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\MediaAsset;
use App\Models\Page;
use App\Models\User;
use App\Repositories\Audit\AuditLogRepository;
use App\Repositories\Contact\ContactMessageRepository;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Content\PageRepository;
use App\Repositories\Content\TagRepository;
use App\Repositories\Media\MediaAssetRepository;
use App\Repositories\Redirects\RedirectRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Localization\LocalizationConfig;
use Carbon\CarbonImmutable;

/**
 * Collect the content overview of the panel dashboard. A block is computed
 * only when the user may open the matching list, so the dashboard never
 * reveals more than the navigation does.
 */
class BuildDashboardOverview
{
    public const int RECENT_CONTACT_DAYS = 7;

    public const int RECENT_ACTIVITY_LIMIT = 6;

    public const int CHART_DAYS = 30;

    public const int LIST_LIMIT = 6;

    public const int PUBLISHING_DAYS = 30;

    public const int SCHEDULED_SOON_HOURS = 48;

    public const int STALE_DRAFT_DAYS = 14;

    public function __construct(
        private readonly LocalizationConfig $localization,
        private readonly SiteSettingsRepository $siteSettings,
        private readonly ArticleRepository $articles,
        private readonly PageRepository $pages,
        private readonly ContactMessageRepository $contactMessages,
        private readonly MediaAssetRepository $media,
        private readonly AuditLogRepository $auditLogs,
        private readonly TagRepository $tags,
        private readonly RedirectRepository $redirects,
        private readonly ResolveDashboardLayout $resolveLayout,
    ) {}

    public function handle(User $user): DashboardOverviewData
    {
        $locale = $this->localization->getPublicDefault();
        $now = CarbonImmutable::now();
        $layout = $this->resolveLayout->handle($user);
        $shown = [];
        foreach ($layout as $entry) {
            $shown[$entry->id] = $entry;
        }
        $visible = fn (DashboardWidget $widget): bool => isset($shown[$widget->value]) && $shown[$widget->value]->visible;
        $range = fn (DashboardWidget $widget): int => isset($shown[$widget->value]) ? ($shown[$widget->value]->range ?? self::CHART_DAYS) : self::CHART_DAYS;

        return new DashboardOverviewData(
            siteName: $this->siteSettings->current($locale)->name,
            contentLocale: $locale,
            articles: $user->can('viewAny', Article::class)
                ? $this->articles->statusCounts($locale, $now)
                : null,
            pages: $user->can('viewAny', Page::class)
                ? $this->pages->statusCounts($locale, $now)
                : null,
            contact: $user->can('viewAny', ContactMessage::class)
                ? $this->contactMessages->dashboardCounts($now, self::RECENT_CONTACT_DAYS, $range(DashboardWidget::MessagesChart))
                : null,
            quarantinedMedia: $user->can('viewAny', MediaAsset::class)
                ? $this->media->quarantinedCount()
                : null,
            recentActivity: $user->can('viewAny', AuditLog::class)
                ? array_values($this->auditLogs->latest(self::RECENT_ACTIVITY_LIMIT)
                    ->map(fn (AuditLog $log): AuditLogListItemData => AuditLogListItemData::fromAuditLog($log))
                    ->all())
                : null,
            publishing: $user->can('viewAny', Article::class)
                ? $this->articles->publishing($locale, $now, self::PUBLISHING_DAYS)
                : null,
            attention: $this->attention($user, $locale, $now),
            canCreateArticles: $user->can('create', Article::class),
            canCreatePages: $user->can('create', Page::class),
            layout: $layout,
            publishingChart: $visible(DashboardWidget::PublishingChart)
                ? $this->articles->publishedPerDay($locale, $now, $range(DashboardWidget::PublishingChart))
                : null,
            topTags: $visible(DashboardWidget::TopTags)
                ? $this->tags->topPublished($locale, $this->localization->getPublicDefault(), self::LIST_LIMIT)
                : null,
            notFound: $visible(DashboardWidget::NotFound)
                ? $this->redirects->topNotFound(self::LIST_LIMIT)
                : null,
        );
    }

    private function attention(User $user, string $locale, CarbonImmutable $now): AttentionData
    {
        $canArticles = $user->can('viewAny', Article::class);
        $canPages = $user->can('viewAny', Page::class);
        $canMedia = $user->can('viewAny', MediaAsset::class);
        $scheduledArticles = $canArticles ? $this->articles->scheduledWithin($locale, $now, self::SCHEDULED_SOON_HOURS) : 0;
        $scheduledSoon = $canArticles || $canPages
            ? $scheduledArticles
                + ($canPages ? $this->pages->scheduledWithin($locale, $now, self::SCHEDULED_SOON_HOURS) : 0)
            : null;

        return new AttentionData(
            failedMessages: $user->can('viewAny', ContactMessage::class)
                ? $this->contactMessages->failedCount()
                : null,
            quarantinedMedia: $canMedia ? $this->media->quarantinedCount() : null,
            rejectedMedia: $canMedia ? $this->media->rejectedCount() : null,
            scheduledSoon: $scheduledSoon,
            scheduledSoonInArticles: $scheduledArticles > 0,
            staleDrafts: $canArticles
                ? $this->articles->staleDrafts($locale, $now, self::STALE_DRAFT_DAYS)
                : null,
            adminsWithoutTwoFactor: $user->can('viewAny', User::class)
                ? User::query()->role(UserRole::Admin->value)->whereNull('two_factor_confirmed_at')->count()
                : null,
            soonHours: self::SCHEDULED_SOON_HOURS,
            staleDays: self::STALE_DRAFT_DAYS,
        );
    }
}
