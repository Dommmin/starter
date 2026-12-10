<?php

namespace App\Actions\Contact;

use App\Models\ContactMessage;
use App\Models\User;
use App\Notifications\ContactMessageReceived;
use App\Services\Push\PushConfig;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Queue a push to every account that has a subscribed device and may read
 * contact messages. Best effort: a failure is logged without content and
 * the submission succeeds.
 */
class NotifyPanelAboutContactMessage
{
    public function __construct(private readonly PushConfig $push) {}

    public function handle(ContactMessage $contactMessage): void
    {
        try {
            if (! $this->push->isEnabled()) {
                return;
            }

            $recipients = User::query()
                ->whereHas('pushSubscriptions')
                ->get()
                ->filter(fn (User $user): bool => $user->can('view', $contactMessage));

            Notification::send($recipients, new ContactMessageReceived($contactMessage));
        } catch (Throwable $exception) {
            Log::warning('Contact message push could not be queued.', [
                'contact_message_id' => $contactMessage->id,
                'exception' => $exception::class,
            ]);
        }
    }
}
