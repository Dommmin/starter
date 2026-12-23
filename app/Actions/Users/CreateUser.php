<?php

namespace App\Actions\Users;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\SecurityEventType;
use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Services\Security\SecurityEvents;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PrivilegedPermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Create an account on behalf of an administrator (or the console): an
 * unusable random password, the chosen role (or none) and
 * `user.created` in the audit log, all in one transaction. The invitation
 * with a set-password link is queued after the commit; nobody sets or sees
 * a password. Only the console may pass a password instead (a server
 * without outgoing mail): the account is then verified and not invited.
 */
class CreateUser
{
    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly ResolveAssignableRole $resolveRole,
        private readonly RecordAuditEvent $audit,
        private readonly SecurityEvents $securityEvents,
        private readonly GrantGuard $grantGuard,
    ) {}

    /**
     * @param  User|null  $actor  Null when the account is created from the console.
     * @param  string|null  $role  Exact name of a built-in or panel role.
     * @param  string|null  $password  Console only: a validated password chosen by the operator.
     *
     * @throws AuthorizationException When the actor may not create accounts.
     * @throws ValidationException When the role cannot be assigned (`role`).
     */
    public function handle(?User $actor, string $name, string $email, ?string $role, #[SensitiveParameter] ?string $password = null): User
    {
        $user = DB::transaction(function () use ($actor, $name, $email, $role, $password): User {
            $this->lockAccounts->handle($actor);

            if ($actor !== null) {
                Gate::forUser($actor)->authorize('create', User::class);
            }

            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => $password ?? Str::password(64),
            ]);

            if ($password !== null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            if ($role !== null) {
                $user->assignRole($this->resolveRole->handle($actor, $role));
            }

            $this->audit->handle(AuditAction::UserCreated, $user, $actor, [
                'name' => RecordAuditEvent::redacted(),
                'email' => RecordAuditEvent::redacted(),
                'role' => RecordAuditEvent::change(null, $role),
            ]);

            if (PrivilegedPermissions::among($this->grantGuard->held($user)) !== []) {
                $this->securityEvents->record(SecurityEventType::AdminCreated, ['subject_user_id' => $user->id], $actor);
            }

            return $user;
        });

        if ($password === null) {
            $user->notify(new AccountInvitation);
        }

        return $user;
    }
}
