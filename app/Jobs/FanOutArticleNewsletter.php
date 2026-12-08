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
 * Queues one mail per active reader of the article's language. A single try:
 * a repeat after a partial run would mail the same people twice.
 */
class FanOutArticleNewsletter implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $translationId)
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

        NewsletterSubscriber::query()
            ->where('status', NewsletterStatus::Active)
            ->where('locale', $translation->locale)
            ->chunkById(200, function ($subscribers) use ($translation, $url, $links): void {
                foreach ($subscribers as $subscriber) {
                    $subscriber->notify(new NewArticle($translation, $url, $links->unsubscribe($subscriber)));
                }
            });
    }
}
