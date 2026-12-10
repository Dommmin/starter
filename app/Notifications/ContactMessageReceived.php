<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Push about a new contact message, for panel accounts that may read it.
 * Only the sender's name is shown; the text stays in the panel.
 */
class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public readonly ContactMessage $contactMessage)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return [PushChannel::class];
    }

    /** The permission may be gone by the time the worker runs. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $notifiable->can('view', $this->contactMessage);
    }

    public function toWebPush(User $notifiable): WebPushMessage
    {
        $locale = $notifiable->preferredLocale();

        return (new WebPushMessage)
            ->title((string) config('app.name'))
            ->body(__('admin.push.contact', ['name' => $this->contactMessage->name], $locale))
            ->tag('contact-message-'.$this->contactMessage->id)
            ->data(['url' => route('admin.contact.show', $this->contactMessage, absolute: false)]);
    }
}
