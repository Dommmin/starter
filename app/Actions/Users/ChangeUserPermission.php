<?php

namespace App\Actions\Users;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Give a reserved permission directly to an account, or take it away, and
 * audit the change as `user.permission_changed` in the same transaction. An
 * unchanged account is not audited. Only the console calls it: the panel has
 * no way to give a permission past the roles.
 */
class ChangeUserPermission
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly RecordAuditEvent $audit,
        private readonly PermissionRegistrar $registrar,
    ) {}

    public function handle(User $user, Permission $permission, bool $isGranted): void
    {
        if (! in_array($permission, Permission::reserved(), true)) {
            throw new InvalidArgumentException("The permission [{$permission->value}] comes from a role.");
        }

        DB::transaction(function () use ($user, $permission, $isGranted): void {
            $this->lockAccounts->handle(null, $user);
            $user->unsetRelation('permissions');

            if ($user->hasDirectPermission($permission->value) === $isGranted) {
                return;
            }

            if ($isGranted) {
                $user->givePermissionTo($permission->value);
            } else {
                $user->revokePermissionTo($permission->value);
            }

            $this->audit->handle(AuditAction::UserPermissionChanged, $user, null, [
                'permission' => $isGranted
                    ? RecordAuditEvent::change(null, $permission->value)
                    : RecordAuditEvent::change($permission->value, null),
            ]);

            DB::afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        });
    }
}
