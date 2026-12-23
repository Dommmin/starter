<?php

namespace App\Actions\Notifications;

use App\Data\Admin\Notifications\NotificationCenterData;
use App\Data\Admin\Notifications\PanelNotificationData;
use App\Enums\PanelNotificationKind;
use App\Models\User;
use App\Repositories\Notifications\PanelNotificationRepository;
use Illuminate\Notifications\DatabaseNotification;

class BuildNotificationCenter
{
    public function __construct(private readonly PanelNotificationRepository $notifications) {}

    public function handle(User $user): NotificationCenterData
    {
        return new NotificationCenterData(
            unread: $this->notifications->unreadCount($user),
            items: array_values($this->notifications->latest($user)->map(function (DatabaseNotification $notification) use ($user): PanelNotificationData {
                $kind = PanelNotificationKind::from($notification->type);

                return new PanelNotificationData(
                    id: $notification->id,
                    kind: $kind,
                    label: $notification->data['label'] ?? null,
                    url: $user->hasPermission($kind->screenPermission()) ? $kind->url((int) $notification->data['subjectId']) : null,
                    read: $notification->read_at !== null,
                    createdAt: (string) $notification->created_at?->toIso8601String(),
                );
            })->all()),
        );
    }
}
