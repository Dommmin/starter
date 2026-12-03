<?php

namespace Database\Seeders;

use App\Models\Project;
use Illuminate\Database\Seeder;

/**
 * Local sample projects built from ProjectFactory.
 */
class ProjectSeeder extends Seeder
{
    public function run(): void
    {
        Project::factory()->count(10)->create();
    }
}
