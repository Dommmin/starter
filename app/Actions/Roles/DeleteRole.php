<?php

namespace App\Actions\Roles;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Users\LockAccounts;
use App\Enums\AuditAction;
use App\Models\User;
use App\Support\Permissions\RoleWriteLock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Delete a role made in the panel that no account uses. The accounts are
 * counted under the lock of the role row, which also holds back a concurrent
 * assignment, because the database would silently drop the assignments.
 */
class DeleteRole
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly RoleWriteLock $lock,
        private readonly RecordAuditEvent $audit,
        private readonly PermissionRegistrar $registrar,
    ) {}

    /**
     * @throws AuthorizationException When the actor may not delete the role.
     * @throws ValidationException When an account uses the role (`role`).
     */
    public function handle(User $actor, Role $role): void
    {
        DB::transaction(function () use ($actor, $role): void {
            // Users rows before role rows; also reloads the actor's permissions.
            $this->lockAccounts->handle($actor);
            $this->lock->acquire();

            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            Gate::forUser($actor)->authorize('delete', $locked);

            $accounts = DB::table(config('permission.table_names.model_has_roles'))
                ->where($this->registrar->pivotRole, $locked->getKey())
                ->count();

            if ($accounts > 0) {
                throw ValidationException::withMessages([
                    'role' => __('admin.roles.inUse', ['count' => $accounts]),
                ]);
            }

            $this->audit->handle(AuditAction::RoleDeleted, $locked, $actor, [
                'name' => RecordAuditEvent::change($locked->name, null),
                ...RolePermissionChanges::between($locked->permissions->pluck('name')->all(), []),
            ]);

            $locked->delete();

            DB::afterCommit(fn () => $this->registrar->forgetCachedPermissions());
        });
    }
}
