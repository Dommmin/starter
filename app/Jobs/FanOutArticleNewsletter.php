<?php

namespace App\Jobs;

use App\Enums\NewsletterStatus;
use App\Models\ArticleTranslation;
use App\Models\NewsletterSubscriber;
use App\Notifications\Newsletter\NewArticle;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Services\Newsletter\NewsletterLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Queues one mail per active reader of the article's language, a batch per
 * job; each full batch queues the next, so the job stays under the worker
 * timeout however long the list is. A single try: a repeat after a partial
 * run would mail the same people twice.
 */
class FanOutArticleNewsletter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public const int BATCH = 200;

    public function __construct(public readonly int $translationId, public readonly int $afterId = 0)
    {
        $this->afterCommit();
    }

    public function handle(LocalizedUrlGenerator $urls, NewsletterLinks $links): void
    {
        $translation = ArticleTranslation::query()->published()->find($this->translationId);

        if ($translation === null) {
            return;
        }

        $url = $urls->url('articles.show', ['slug' => $translation->slug], $translation->locale);

        $subscribers = NewsletterSubscriber::query()
            ->where('status', NewsletterStatus::Active)
            ->where('locale', $translation->locale)
            ->where('id', '>', $this->afterId)
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        foreach ($subscribers as $subscriber) {
            $subscriber->notify(new NewArticle($translation, $url, $links->unsubscribe($subscriber)));
        }

        if ($subscribers->count() === self::BATCH) {
            self::dispatch($this->translationId, $subscribers->last()->id);
        }
    }
}
