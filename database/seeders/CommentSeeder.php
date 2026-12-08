<?php

namespace Database\Seeders;

use App\Enums\CommentStatus;
use App\Models\ArticleTranslation;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * A short sample thread under one article, so the module has something to
 * show. No factory: the public demo runs without Faker. Idempotent.
 */
class CommentSeeder extends Seeder
{
    public function run(): void
    {
        $translation = ArticleTranslation::query()->orderBy('id')->first();
        $author = User::query()->where('email', DemoContent::USER_EMAIL)->first();

        if ($translation === null || $author === null || Comment::query()->exists()) {
            return;
        }

        $root = Comment::query()->create([
            'article_id' => $translation->article_id,
            'locale' => $translation->locale,
            'user_id' => $author->id,
            'body' => 'This is a sample comment. Reply to try the thread.',
            'status' => CommentStatus::Approved,
        ]);

        Comment::query()->create([
            'article_id' => $translation->article_id,
            'locale' => $translation->locale,
            'user_id' => $author->id,
            'parent_id' => $root->id,
            'body' => 'And this is a sample reply.',
            'status' => CommentStatus::Approved,
        ]);
    }
}
