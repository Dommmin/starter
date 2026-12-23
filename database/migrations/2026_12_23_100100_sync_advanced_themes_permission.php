<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create the reserved permission of the advanced theme editor. No role
     * gets it; permissions given directly to accounts stay as they are.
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
