<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as PermissionRole;

/**
 * Panel role. The package documents its id as `int|string`; without a database
 * Wayfinder reads the type of route parameters from here.
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Permission> $permissions
 * @property-read Collection<int, User> $users
 * @property-read Collection<int, User> $accountsWithDirectPermissions
 */
class Role extends PermissionRole
{
    /**
     * Accounts of this role that also hold permissions given to them directly,
     * with those permissions. A change of the role changes these accounts.
     *
     * @return BelongsToMany<User, $this>
     */
    public function accountsWithDirectPermissions(): BelongsToMany
    {
        return $this->users()->has('permissions')->with('permissions');
    }
}
