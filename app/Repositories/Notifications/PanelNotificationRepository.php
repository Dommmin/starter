<?php

namespace App\Repositories\Notifications;

use App\Enums\PanelNotificationKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Entries of one account. Every query is limited to the kinds the account
 * may handle now, so a revoked permission also hides older entries.
 */
class PanelNotificationRepository
{
    private const int LISTED = 30;

    private const int KEPT_DAYS = 90;

    /**
     * @return Collection<int, DatabaseNotification>
     */
    public function latest(User $user): Collection
    {
        return $this->visible($user)->limit(self::LISTED)->get();
    }

    public function unreadCount(User $user): int
    {
        return $this->visible($user)->whereNull('read_at')->count();
    }

    /** False when the entry is not one of this account's. */
    public function markRead(User $user, string $id): bool
    {
        $notification = $this->visible($user)->whereKey($id)->first();

        $notification?->markAsRead();

        return $notification !== null;
    }

    public function markAllRead(User $user): void
    {
        $this->visible($user)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function deleteRead(User $user): void
    {
        $user->notifications()->whereNotNull('read_at')->delete();
    }

    public function prune(): void
    {
        DatabaseNotification::query()->where('created_at', '<', now()->subDays(self::KEPT_DAYS))->delete();
    }

    /**
     * @return MorphMany<DatabaseNotification, User>
     */
    private function visible(User $user): MorphMany
    {
        $kinds = array_filter(
            PanelNotificationKind::cases(),
            fn (PanelNotificationKind $kind): bool => $kind->isAvailable() && $user->hasPermission($kind->permission()),
        );

        return $user->notifications()->whereIn('type', array_column($kinds, 'value'));
    }
}
