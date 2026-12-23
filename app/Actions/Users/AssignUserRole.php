<?php

namespace App\Actions\Users;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Assign or revoke (null) the role of a user and audit the change as
 * `user.role_changed` in the same transaction. An unchanged role is not
 * audited. An account has at most one role: assigning replaces the previous
 * one, revoking removes every role. With an actor, both the account and the
 * role have to be within the actor's permissions.
 */
class AssignUserRole
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly ResolveAssignableRole $resolveRole,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  string|null  $role  Exact name of a built-in or panel role.
     * @param  User|null  $actor  Null when the change comes from the console.
     *
     * @throws AuthorizationException When the actor may not edit the account.
     * @throws ValidationException When the role cannot be assigned (`role`).
     */
    public function handle(User $user, ?string $role, ?User $actor): void
    {
        DB::transaction(function () use ($user, $role, $actor): void {
            $this->lockAccounts->handle($actor, $user);
            $user->unsetRelation('roles')->unsetRelation('permissions');

            if ($actor !== null) {
                Gate::forUser($actor)->authorize('update', $user);
            }

            $previousRole = $user->panelRoleName();

            if ($previousRole === $role) {
                return;
            }

            $assigned = $role === null ? null : $this->resolveRole->handle($actor, $role);

            $user->loadMissing('roles')->syncRoles($assigned === null ? [] : [$assigned]);

            $this->audit->handle(AuditAction::UserRoleChanged, $user, $actor, [
                'role' => RecordAuditEvent::change($previousRole, $role),
            ]);
        });
    }
}
