<?php

namespace App\Actions\Notifications;

use App\Enums\PanelNotificationKind;
use App\Models\User;
use App\Notifications\PanelNotification;
use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Put an event under the bell of every panel account allowed to handle it.
 * An account that has not read the same event about the same record yet
 * gets no second entry. Best effort: a failure is logged without content
 * and the operation that caused the event succeeds.
 */
class NotifyPanel
{
    /**
     * @param  (Closure(User): ?string)|null  $label  A public title in the recipient's language.
     */
    public function handle(PanelNotificationKind $kind, int $subjectId, ?Closure $label = null, ?int $exceptUserId = null): void
    {
        try {
            if (! $kind->isAvailable()) {
                return;
            }

            $recipients = User::query()
                ->whereHas('roles')
                ->when($exceptUserId !== null, fn ($query) => $query->whereKeyNot($exceptUserId))
                ->with(['unreadNotifications' => fn ($query) => $query->where('type', $kind->value)])
                ->get()
                ->filter(fn (User $user): bool => $user->hasPermission($kind->permission())
                    && ! $user->unreadNotifications->contains(
                        fn ($notification): bool => ($notification->data['subjectId'] ?? null) === $subjectId,
                    ));

            foreach ($recipients as $recipient) {
                Notification::sendNow($recipient, new PanelNotification($kind, $subjectId, $label ? $label($recipient) : null));
            }
        } catch (Throwable $exception) {
            Log::warning('Panel notification could not be stored.', [
                'kind' => $kind->value,
                'subject_id' => $subjectId,
                'exception' => $exception::class,
            ]);
        }
    }
}
