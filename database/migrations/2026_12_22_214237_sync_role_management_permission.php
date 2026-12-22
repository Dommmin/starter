<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create the role management permission and give every built-in role its
     * matrix again. The seeder is idempotent and leaves custom roles alone.
     */
    public function up(): void
    {
        app()->call([new RolePermissionSeeder, 'run']);
    }

    public function down(): void
    {
        //
    }
};
