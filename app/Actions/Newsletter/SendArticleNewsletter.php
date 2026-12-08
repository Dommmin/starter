<?php

namespace App\Actions\Newsletter;

use App\Jobs\FanOutArticleNewsletter;
use App\Models\ArticleTranslation;
use Illuminate\Validation\ValidationException;

class SendArticleNewsletter
{
    /**
     * One broadcast per language of an article, ever. The claim is a single
     * conditional update, so a double click cannot send twice.
     *
     * @throws ValidationException
     */
    public function handle(ArticleTranslation $translation): void
    {
        $claimed = ArticleTranslation::query()
            ->published()
            ->whereKey($translation->id)
            ->whereNull('newsletter_sent_at')
            ->toBase()
            ->update(['newsletter_sent_at' => now()]);

        if ($claimed === 0) {
            throw ValidationException::withMessages(['locale' => __('admin.newsletter.notSendable')]);
        }

        FanOutArticleNewsletter::dispatch($translation->id);
    }
}
