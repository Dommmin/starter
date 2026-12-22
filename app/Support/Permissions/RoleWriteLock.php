<?php

namespace App\Support\Permissions;

use App\Enums\UserRole;
use Spatie\Permission\Models\Role;

/**
 * Lets one change of the roles run at a time, so the duplicate check of a name
 * that differs only in letter case cannot be passed twice. Locks the row of
 * the administrator role. Taken after LockAccounts (users rows before role
 * rows) and before any non-locking read of the caller's transaction, so later
 * reads see what the previous holder committed.
 */
class RoleWriteLock
{
    public function acquire(): void
    {
        Role::query()
            ->where('name', UserRole::Admin->value)
            ->where('guard_name', 'web')
            ->lockForUpdate()
            ->value('id');
    }
}
