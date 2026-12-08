<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create the comment permissions and give every role its matrix again.
     * The seeder is idempotent.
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
