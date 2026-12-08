<?php

namespace Database\Factories;

use App\Enums\ReactionTarget;
use App\Models\Article;
use App\Models\Comment;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reaction>
 */
class ReactionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'reactable_type' => ReactionTarget::Article,
            'reactable_id' => Article::factory(),
            'value' => 1,
        ];
    }

    public function on(Article|Comment $target): static
    {
        return $this->state(fn (): array => [
            'reactable_type' => $target instanceof Article ? ReactionTarget::Article : ReactionTarget::Comment,
            'reactable_id' => $target->id,
        ]);
    }

    public function dislike(): static
    {
        return $this->state(fn (): array => ['value' => -1]);
    }
}
