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
 * Permanently delete an account. UserPolicy denies self-deletion and the
 * deletion of an account that holds more than the actor.
 * The last administrator cannot be deleted. Authored content and audit
 * entries keep existing with a null author (FK `nullOnDelete`); passkeys
 * are removed with the account. `user.deleted` records only the former role.
 */
class DeleteUser
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly GuardLastAdministrator $guardLastAdministrator,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @throws AuthorizationException When the actor may not delete the account.
     * @throws ValidationException When the account is the last administrator (`user`).
     */
    public function handle(User $actor, User $user): void
    {
        $administrators = $this->guardLastAdministrator->rowsToLock($user);

        DB::transaction(function () use ($actor, $user, $administrators): void {
            /** @var User $locked */
            $locked = $this->lockAccounts->handle($actor, $user, $administrators);

            Gate::forUser($actor)->authorize('delete', $locked);

            if ($this->guardLastAdministrator->holds($locked)) {
                $this->guardLastAdministrator->handle($locked, 'user');
            }

            $this->audit->handle(AuditAction::UserDeleted, $locked, $actor, [
                'role' => RecordAuditEvent::change($locked->panelRoleName(), null),
            ]);

            $locked->delete();
        });
    }
}
