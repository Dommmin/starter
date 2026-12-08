<?php

namespace Database\Seeders;

use App\Models\ArticleCta;
use Illuminate\Database\Seeder;

class ArticleCtaSeeder extends Seeder
{
    public function run(): void
    {
        ArticleCta::factory()->default()->create();
    }
}
