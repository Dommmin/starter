<?php

namespace App\Services\ResponseCache;

use App\Models\AiSetting;
use App\Models\AuditLog;
use App\Models\ContactMessage;
use App\Models\ContentPreviewLink;
use App\Models\ContentRevision;
use App\Models\DashboardPreference;
use App\Models\NewsletterSubscriber;
use App\Models\NotFoundLog;
use App\Models\PagespeedResult;
use App\Models\SavedListView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\ResponseCache\Facades\ResponseCache;

/**
 * Clears the whole full-page cache. A small site is rebuilt in a few
 * requests, so there is no per-page invalidation to get wrong.
 */
class PageCache
{
    /** Records that never appear on a public page; visitors create several of them. */
    private const array PRIVATE_MODELS = [
        AiSetting::class,
        AuditLog::class,
        ContactMessage::class,
        ContentPreviewLink::class,
        ContentRevision::class,
        DashboardPreference::class,
        NewsletterSubscriber::class,
        NotFoundLog::class,
        PagespeedResult::class,
        SavedListView::class,
    ];

    public static function clear(): void
    {
        if (! config('responsecache.enabled')) {
            return;
        }

        // After the commit, so a request in between cannot store the old data again.
        DB::afterCommit(static fn () => ResponseCache::clear());
    }

    public static function clearForModel(Model $model): void
    {
        if (! in_array($model::class, self::PRIVATE_MODELS, true)) {
            self::clear();
        }
    }
}
