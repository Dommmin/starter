<?php

namespace App\Notifications\Channels;

use App\Services\Push\PushConfig;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Sends through the webpush channel with the keys from the panel. The
 * package channel is resolved per send because the notification manager
 * keeps channel instances for the whole life of a queue worker.
 */
class PushChannel
{
    public function __construct(private readonly PushConfig $config) {}

    public function send(mixed $notifiable, Notification $notification): void
    {
        if (! $this->config->apply()) {
            return;
        }

        app(WebPushChannel::class)->send($notifiable, $notification);
    }
}
