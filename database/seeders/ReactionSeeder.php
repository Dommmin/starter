<?php

namespace Database\Seeders;

use App\Models\Comment;
use App\Models\Reaction;
use Illuminate\Database\Seeder;

class ReactionSeeder extends Seeder
{
    /**
     * Local demo data: a few likes on whatever comments exist.
     */
    public function run(): void
    {
        Comment::query()->limit(5)->get()
            ->each(fn (Comment $comment) => Reaction::factory()->count(2)->on($comment)->create());
    }
}
