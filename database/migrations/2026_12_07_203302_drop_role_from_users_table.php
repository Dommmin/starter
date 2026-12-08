<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The panel role lives in the role tables (spatie/laravel-permission) and
     * was backfilled from this column by the seed_roles_and_permissions
     * migration, which runs first. An installation that never ran the removed
     * add_role_to_users_table migration does not have the column.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'role')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('role');
        });
    }

    /**
     * Restore the column for a rollback; the role data stays in the role
     * tables, so the column is empty again.
     */
    public function down(): void
    {
        if (Schema::hasColumn('users', 'role')) {
            return;
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('role', 32)->nullable()->after('admin_locale');
        });
    }
};
