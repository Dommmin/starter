<?php

namespace App\Jobs;

use App\Models\ArticleTranslation;
use App\Services\Seo\ArticleOgImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Draw or remove the sharing image of one translation, as it is now.
 */
class SyncArticleOgImage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $translationId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ArticleOgImage $images): void
    {
        $translation = ArticleTranslation::query()->with('article')->find($this->translationId);

        // Trashed or deleted: nothing public may keep the title.
        if ($translation === null) {
            $images->forget($this->translationId);

            return;
        }

        $images->sync($translation);
    }
}
