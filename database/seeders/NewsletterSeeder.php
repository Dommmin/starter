<?php

namespace Database\Seeders;

use App\Models\NewsletterSubscriber;
use Illuminate\Database\Seeder;

class NewsletterSeeder extends Seeder
{
    /**
     * Local demo data: a few synthetic subscribers.
     */
    public function run(): void
    {
        NewsletterSubscriber::factory()->active()->count(5)->create();
        NewsletterSubscriber::factory()->count(2)->create();
    }
}
