<?php

namespace App\Notifications\Newsletter;

use App\Enums\NewsletterStatus;
use App\Models\ArticleTranslation;
use App\Models\NewsletterSubscriber;
use Illuminate\Notifications\Messages\MailMessage;

class NewArticle extends NewsletterMail
{
    public function __construct(
        public readonly ArticleTranslation $translation,
        public readonly string $url,
        public readonly string $unsubscribeUrl,
    ) {
        parent::__construct();
    }

    /** The reader may have left, or the article been taken down, since queueing. */
    public function shouldSend(NewsletterSubscriber $notifiable, string $channel): bool
    {
        return NewsletterSubscriber::query()->whereKey($notifiable->id)->where('status', NewsletterStatus::Active)->exists()
            && ArticleTranslation::query()->published()->whereKey($this->translation->id)->exists();
    }

    public function toMail(NewsletterSubscriber $notifiable): MailMessage
    {
        // Mail lines are markdown and the title is typed by an editor.
        $title = trim((string) preg_replace('/[\[\]<>*_`#|~\\\\]/u', ' ', $this->translation->title));
        $mail = $this->mail($notifiable, 'article', ['title' => $title]);

        if (filled($this->translation->excerpt)) {
            $mail->line(e((string) $this->translation->excerpt));
        }

        $mail->action(__('public.newsletter.mail.article.action', [], $notifiable->locale), $this->url);

        return $this->withUnsubscribe($mail, $notifiable, $this->unsubscribeUrl);
    }
}
