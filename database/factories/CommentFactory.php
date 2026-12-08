<?php

namespace Database\Factories;

use App\Enums\CommentStatus;
use App\Models\Article;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Comment>
 */
class CommentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'article_id' => Article::factory(),
            'locale' => 'en',
            'user_id' => User::factory(),
            'parent_id' => null,
            'body' => fake()->sentence(),
            'status' => CommentStatus::Approved,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['status' => CommentStatus::Pending]);
    }

    public function hidden(): static
    {
        return $this->state(fn (): array => ['status' => CommentStatus::Hidden]);
    }

    public function replyTo(Comment $parent): static
    {
        return $this->state(fn (): array => [
            'article_id' => $parent->article_id,
            'locale' => $parent->locale,
            'parent_id' => $parent->id,
        ]);
    }
}
