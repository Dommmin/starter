<?php

namespace App\Notifications;

use App\Enums\CommentStatus;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Services\Push\PushConfig;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * A queued mail about one comment, sent after the transaction commits. The
 * comment text stays on the site: the mail only names who wrote and links
 * there.
 */
abstract class CommentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    /** A comment removed before the worker runs ends the job quietly. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly Comment $comment,
        public readonly string $url,
    ) {
        $this->afterCommit();
    }

    /** Key of the `public.comments.mail.*` texts. */
    abstract protected function key(): string;

    /** The state the comment must still be in when the mail leaves. */
    protected function expectedStatus(): CommentStatus
    {
        return CommentStatus::Approved;
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return app(PushConfig::class)->isEnabled() && $notifiable->pushSubscriptions()->exists()
            ? ['mail', PushChannel::class]
            : ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->comment_notifications && Comment::query()
            ->whereKey($this->comment->id)
            ->whereNull('deleted_at')
            ->where('status', $this->expectedStatus())
            ->exists();
    }

    public function toWebPush(User $notifiable): WebPushMessage
    {
        $locale = $notifiable->admin_locale ?: $this->comment->locale;

        $prefix = 'public.comments.mail.'.$this->key();

        return (new WebPushMessage)
            ->title((string) config('app.name'))
            ->body(__("{$prefix}.line", $this->replacements(), $locale))
            ->tag('comment-'.$this->comment->id)
            ->data(['url' => $this->url]);
    }

    public function toMail(User $notifiable): MailMessage
    {
        $locale = $notifiable->admin_locale ?: $this->comment->locale;
        $replace = $this->replacements();
        $prefix = 'public.comments.mail.'.$this->key();

        return (new MailMessage)
            ->subject(__("{$prefix}.subject", $replace, $locale))
            ->line(__("{$prefix}.line", $replace, $locale))
            ->action(__("{$prefix}.action", $replace, $locale), $this->url)
            ->line(__('public.comments.mail.optOut', ['url' => route('profile.edit')], $locale));
    }

    /**
     * @return array{name: string, app: string}
     */
    private function replacements(): array
    {
        // The name is typed by the author and mail lines are markdown.
        $name = trim((string) preg_replace('/[\[\]()<>*_`#!|~\\\\]|:\/\//u', ' ', (string) $this->comment->author?->name));

        return ['name' => $name, 'app' => (string) config('app.name')];
    }
}
