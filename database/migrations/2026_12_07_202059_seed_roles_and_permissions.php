<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Seed the fixed roles and permissions, then move the panel role of every
     * existing account from the `users.role` column into the role tables.
     *
     * The backfill is idempotent: an account that already has the role is
     * skipped, so a repeated run changes nothing. Accounts without a role stay
     * without panel access, exactly as before.
     */
    public function up(): void
    {
        app()->call([new RolePermissionSeeder, 'run']);

        $this->backfillUserRoles();
    }

    /**
     * The role tables are removed by the package migration; there is nothing
     * to undo here.
     */
    public function down(): void
    {
        //
    }

    private function backfillUserRoles(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            return;
        }

        User::query()
            ->whereNotNull('role')
            ->orderBy('id')
            ->each(function (User $user): void {
                // The raw column: the model exposes the role from the role tables.
                $role = UserRole::tryFrom((string) ($user->getAttributes()['role'] ?? ''));

                if ($role === null || $user->hasRole($role->value)) {
                    return;
                }

                $user->assignRole($role->value);
            });
    }
};
