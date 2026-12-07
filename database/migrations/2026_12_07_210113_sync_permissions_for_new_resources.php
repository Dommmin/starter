<?php

use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Create the permissions of the resources that arrived with develop
     * (projects, services, redirects) and the missing contact message
     * update permission, and give every role its matrix again.
     *
     * The seeder is idempotent, so an installation that already has the
     * permissions keeps its roles and only gains the new grants.
     */
    public function up(): void
    {
        app()->call([new RolePermissionSeeder, 'run']);
    }

    /**
     * The permissions belong to the closed set of the application; there is
     * nothing to undo here.
     */
    public function down(): void
    {
        //
    }
};
