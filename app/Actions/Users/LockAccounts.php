<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * Lock the `users` rows of an account change before anything is read or
 * checked. Lock order of the whole application: `users` rows first (by id),
 * then role rows. The actor's row is part of it, because the audit entry
 * refers to it. Must be the first query of the caller's transaction.
 */
class LockAccounts
{
    /**
     * @param  User|null  $actor  Null when the change comes from the console.
     * @param  User|null  $target  Null when the account does not exist yet.
     * @param  array<int, int>  $others  Further rows the caller's checks need, such as the administrators.
     * @return User|null The target as it is now.
     */
    public function handle(?User $actor, ?User $target = null, array $others = []): ?User
    {
        User::query()
            ->whereKey(array_values(array_unique(array_filter([$actor?->getKey(), $target?->getKey(), ...$others]))))
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);

        // Permissions of the actor as they are now, not as loaded earlier.
        $actor?->unsetRelation('roles')->unsetRelation('permissions');

        return $target === null ? null : User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
    }
}
