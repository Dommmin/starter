<?php

namespace App\Observers;

use App\Jobs\SyncArticleOgImage;
use App\Models\Article;
use App\Models\ArticleTranslation;

/**
 * Queue a new sharing image when what it shows, or whether there should be
 * one, changes.
 */
class ArticleOgImageObserver
{
    public function saved(Article|ArticleTranslation $model): void
    {
        if (! config('seo.og_images')) {
            return;
        }

        if ($model instanceof Article) {
            if ($model->wasChanged('cover_media_id')) {
                $this->queue($model->translations()->pluck('id')->all());
            }

            return;
        }

        // `wasRecentlyCreated` stays true for later saves of the same object.
        $isNewAndPublic = $model->wasRecentlyCreated && $model->isVisible();

        if ($isNewAndPublic || $model->wasChanged(['title', 'status', 'published_at'])) {
            $this->queue([$model->id]);
        }
    }

    public function deleted(Article|ArticleTranslation $model): void
    {
        if (! config('seo.og_images')) {
            return;
        }

        // The translations are still stored: a trashed article keeps them.
        $this->queue($model instanceof Article
            ? $model->translations()->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)->pluck('id')->all()
            : [$model->id]);
    }

    public function restored(Article $article): void
    {
        if (config('seo.og_images')) {
            $this->queue($article->translations()->pluck('id')->all());
        }
    }

    public function forceDeleting(Article $article): void
    {
        // The database removes the translations itself, without model events.
        $this->deleted($article);
    }

    /**
     * @param  array<int, mixed>  $translationIds
     */
    private function queue(array $translationIds): void
    {
        foreach ($translationIds as $id) {
            SyncArticleOgImage::dispatch((int) $id)->afterCommit();
        }
    }
}
