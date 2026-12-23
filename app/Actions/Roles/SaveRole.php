<?php

namespace App\Actions\Roles;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Users\LockAccounts;
use App\Data\Admin\Roles\RoleFormData;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Enums\SecurityEventType;
use App\Enums\UserRole;
use App\Models\Role;
use App\Models\User;
use App\Services\Security\SecurityEvents;
use App\Support\Permissions\GrantGuard;
use App\Support\Permissions\PermissionCatalog;
use App\Support\Permissions\PrivilegedPermissions;
use App\Support\Permissions\RoleWriteLock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Create a panel role or change its name and permissions, with the audit
 * entry, in one transaction. Every rule is enforced here: who may change
 * which role (RolePolicy), the version of the form, the name, the closed set
 * of permissions and that nobody grants more than they have.
 */
class SaveRole
{
    private const int MIN_NAME = 2;

    private const int MAX_NAME = 50;

    /** Names of the built-in choices of an account, in every panel language. */
    private const array RESERVED = ['admin', 'editor', 'viewer', 'none'];

    private const array LOCALES = ['en', 'pl', 'de'];

    public function __construct(
        private readonly LockAccounts $lockAccounts,
        private readonly RoleWriteLock $lock,
        private readonly PermissionCatalog $catalog,
        private readonly GrantGuard $grantGuard,
        private readonly RecordAuditEvent $audit,
        private readonly PermissionRegistrar $registrar,
        private readonly SecurityEvents $securityEvents,
    ) {}

    /**
     * @param  Role|null  $role  Null creates a role.
     * @param  list<string>  $permissions
     * @param  string|null  $expectedVersion  Version of the edited form (RoleFormData); required for a change.
     *
     * @throws AuthorizationException When the actor may not create or change the role.
     * @throws ValidationException On `conflict`, `name` or `permissions`.
     */
    public function handle(User $actor, ?Role $role, string $name, array $permissions, ?string $expectedVersion = null): Role
    {
        $name = Str::squish($name);

        return DB::transaction(function () use ($actor, $role, $name, $permissions, $expectedVersion): Role {
            // Users rows before role rows; also reloads the actor's permissions.
            $this->lockAccounts->handle($actor);
            $this->lock->acquire();

            $locked = $role === null ? $this->authorizeCreation($actor) : $this->lockForChange($actor, $role, $expectedVersion);
            $granted = $this->validate($actor, $locked, $name, $permissions);

            $saved = $this->write($actor, $locked, $name, $granted);

            DB::afterCommit(fn () => $this->registrar->forgetCachedPermissions());

            return $saved;
        });
    }

    private function authorizeCreation(User $actor): null
    {
        Gate::forUser($actor)->authorize('create', Role::class);

        return null;
    }

    private function lockForChange(User $actor, Role $role, ?string $expectedVersion): Role
    {
        $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

        Gate::forUser($actor)->authorize('update', $locked);

        if ($expectedVersion !== RoleFormData::versionOf($locked)) {
            throw ValidationException::withMessages(['conflict' => __('admin.roles.conflict')]);
        }

        return $locked;
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string> The normalized permissions to store.
     *
     * @throws ValidationException
     */
    private function validate(User $actor, ?Role $role, string $name, array $permissions): array
    {
        // Normalization adds the view permissions, so they are checked too.
        $granted = $this->catalog->normalize($permissions);

        $errors = array_filter([
            'name' => $this->nameError($role, $name),
            'permissions' => match (true) {
                array_diff($permissions, $this->catalog->names()) !== [] => 'admin.roles.permissionsUnknown',
                array_diff($granted, [Permission::PanelAccess->value]) === [] => 'admin.roles.permissionsEmpty',
                ! $this->grantGuard->covers($actor, $granted) => 'admin.roles.permissionsNotHeld',
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages(array_map(__(...), $errors));
        }

        return $granted;
    }

    /**
     * Letter case is compared in PHP: SQLite folds ASCII letters only.
     *
     * @return string|null Translation key of the error.
     */
    private function nameError(?Role $role, string $name): ?string
    {
        $length = mb_strlen($name);
        $lower = mb_strtolower($name);

        return match (true) {
            $length < self::MIN_NAME || $length > self::MAX_NAME => 'admin.roles.nameLength',
            preg_match('/\p{C}/u', $name) !== 0 => 'admin.roles.nameCharacters',
            // spatie reads `a|b` as a list of role names.
            str_contains($name, '|') => 'admin.roles.nameSeparator',
            in_array($lower, $this->reservedNames(), true) => 'admin.roles.nameReserved',
            Role::query()
                ->where('guard_name', 'web')
                ->when($role, fn ($query) => $query->whereKeyNot($role->getKey()))
                ->pluck('name')
                ->contains(fn (string $taken): bool => mb_strtolower($taken) === $lower) => 'admin.roles.nameTaken',
            default => null,
        };
    }

    /**
     * @return list<string> Lower case.
     */
    private function reservedNames(): array
    {
        // `all` is the value of the list filter that means every role.
        $names = ['all', ...self::RESERVED, ...array_column(UserRole::cases(), 'value')];

        foreach (self::LOCALES as $locale) {
            foreach (self::RESERVED as $reserved) {
                $names[] = (string) trans("admin.users.role.{$reserved}", [], $locale);
            }
        }

        return array_map(mb_strtolower(...), $names);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function write(User $actor, ?Role $role, string $name, array $permissions): Role
    {
        $previousName = $role?->name;
        $previous = $role === null ? [] : array_values($role->permissions->pluck('name')->all());

        $permissionChanges = RolePermissionChanges::between($previous, $permissions);

        if ($role !== null && $previousName === $name && $permissionChanges === []) {
            return $role;
        }

        $role = $this->writeRow($role, $name);

        $role->syncPermissions($permissions);

        $changes = $previousName === $name ? [] : ['name' => RecordAuditEvent::change($previousName, $name)];
        $changes += $permissionChanges;

        $this->audit->handle($previousName === null ? AuditAction::RoleCreated : AuditAction::RoleUpdated, $role, $actor, $changes);
        $this->reportPrivilegeChange($actor, $role, $previous, $permissions);

        return $role;
    }

    /**
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    private function reportPrivilegeChange(User $actor, Role $role, array $before, array $after): void
    {
        $granted = PrivilegedPermissions::among(array_diff($after, $before));
        $revoked = PrivilegedPermissions::among(array_diff($before, $after));

        if ($granted === [] && $revoked === []) {
            return;
        }

        $this->securityEvents->record(SecurityEventType::RolePrivilegesChanged, [
            'role_id' => (int) $role->getKey(),
            'granted' => implode(', ', $granted),
            'revoked' => implode(', ', $revoked),
        ], $actor);
    }

    /**
     * Create or rename the row. A concurrent request that took the name after
     * the check is caught by the unique index.
     *
     * @throws ValidationException When the name is taken (`name`).
     */
    private function writeRow(?Role $role, string $name): Role
    {
        try {
            if ($role === null) {
                return Role::query()->create(['name' => $name, 'guard_name' => 'web']);
            }

            $role->fill(['name' => $name])->save();
            $role->touch();

            return $role;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('admin.roles.nameTaken')]);
        }
    }
}
