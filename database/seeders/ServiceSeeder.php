<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;

/**
 * Local sample services built from ServiceFactory.
 */
class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        Service::factory()->count(10)->create();
    }
}
