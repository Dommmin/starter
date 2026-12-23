<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Keep at least one account with the administrator role. The check must run
 * inside the caller's transaction: it locks the administrator rows, so two
 * concurrent demotions or deletions cannot both pass it. Only a change of an
 * account that holds the role needs it, and such a change locks the rows of
 * `rowsToLock()` together with its own, so all rows are taken by id at once.
 */
class GuardLastAdministrator
{
    public function holds(User $account): bool
    {
        return $account->roles()->where('name', UserRole::Admin->value)->exists();
    }

    /**
     * The administrator rows to lock along with a change of the account; none
     * when it is not an administrator. Call before the transaction: a plain
     * read inside it would fix the MySQL snapshot ahead of the locks.
     *
     * @return array<int, int>
     */
    public function rowsToLock(User $target): array
    {
        return $this->holds($target)
            ? User::query()->role(UserRole::Admin->value)->pluck('users.id')->all()
            : [];
    }

    /**
     * @throws ValidationException When the target is the only administrator.
     */
    public function handle(User $target, string $errorKey): void
    {
        $administratorIds = User::query()
            ->role(UserRole::Admin->value)
            ->lockForUpdate()
            ->pluck('users.id');

        if ($administratorIds->count() === 1 && $administratorIds->first() === $target->id) {
            throw ValidationException::withMessages([
                $errorKey => __('admin.users.lastAdministrator'),
            ]);
        }
    }
}
