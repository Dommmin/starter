<?php

namespace Database\Seeders;

use App\Models\ArticleSeries;
use Illuminate\Database\Seeder;

class ArticleSeriesSeeder extends Seeder
{
    public function run(): void
    {
        ArticleSeries::factory()->count(2)->create();
    }
}
