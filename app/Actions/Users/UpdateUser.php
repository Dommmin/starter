<?php

namespace App\Actions\Users;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Update the name, email and role of an account with optimistic locking,
 * only when the actor holds everything the account holds. Nobody changes
 * their own role, and the last administrator cannot be demoted. A new email
 * address must be verified again. Name and email changes are audited without
 * their values (`user.updated`); role changes go through AssignUserRole.
 */
class UpdateUser
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly AssignUserRole $assignUserRole,
        private readonly GuardLastAdministrator $guardLastAdministrator,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @throws AuthorizationException When the actor may not edit the account.
     * @throws ValidationException On a stale version (`conflict`) or a forbidden role change (`role`).
     */
    public function handle(User $actor, User $user, string $name, string $email, ?string $role, string $expectedUpdatedAt): User
    {
        $emailChanged = false;
        // Only a change that may take the administrator role away needs them.
        $administrators = $role === UserRole::Admin->value ? [] : $this->guardLastAdministrator->rowsToLock($user);

        $user = DB::transaction(function () use ($actor, $user, $name, $email, $role, $expectedUpdatedAt, $administrators, &$emailChanged): User {
            /** @var User $locked */
            $locked = $this->lockAccounts->handle($actor, $user, $administrators);

            Gate::forUser($actor)->authorize('update', $locked);

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.users.conflict'),
                ]);
            }

            $previousRole = $locked->panelRoleName();

            if ($previousRole !== $role) {
                if ($locked->is($actor)) {
                    throw ValidationException::withMessages([
                        'role' => __('admin.users.cannotChangeOwnRole'),
                    ]);
                }

                if ($previousRole === UserRole::Admin->value) {
                    $this->guardLastAdministrator->handle($locked, 'role');
                }
            }

            $locked->fill(['name' => $name, 'email' => $email]);
            $emailChanged = $locked->isDirty('email');

            $changes = [];
            if ($locked->isDirty('name')) {
                $changes['name'] = RecordAuditEvent::redacted();
            }

            if ($emailChanged) {
                $changes['email'] = RecordAuditEvent::redacted();
                $locked->email_verified_at = null;
            }

            $locked->save();

            if ($changes !== []) {
                $this->audit->handle(AuditAction::UserUpdated, $locked, $actor, $changes);
            }

            $this->assignUserRole->handle($locked, $role, $actor);

            return $locked;
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return $user;
    }
}
