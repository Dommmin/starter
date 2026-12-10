<?php

namespace App\Notifications;

use App\Enums\PanelNotificationKind;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * One entry under the bell. It keeps no personal data: only the record's id
 * and, where useful, a public title (article, contact form).
 */
class PanelNotification extends Notification
{
    public function __construct(
        public readonly PanelNotificationKind $kind,
        public readonly int $subjectId,
        public readonly ?string $label = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(User $notifiable): string
    {
        return $this->kind->value;
    }

    /**
     * @return array{subjectId: int, label: string|null}
     */
    public function toDatabase(User $notifiable): array
    {
        return ['subjectId' => $this->subjectId, 'label' => $this->label];
    }
}
