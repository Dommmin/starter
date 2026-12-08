<?php

namespace App\Actions\Reactions;

use App\Enums\ReactionTarget;
use App\Models\Reaction;
use App\Models\User;

class SetReaction
{
    /**
     * Store the account's vote; 0 removes it. Repeating a request changes
     * nothing, so a double click or a retry is harmless.
     */
    public function handle(User $user, ReactionTarget $target, int $targetId, int $value): void
    {
        $key = ['user_id' => $user->id, 'reactable_type' => $target, 'reactable_id' => $targetId];

        if ($value === 0) {
            Reaction::query()->where($key)->delete();

            return;
        }

        // One statement, so two parallel requests cannot collide on the unique key.
        Reaction::query()->upsert(
            [[...$key, 'reactable_type' => $target->value, 'value' => $value]],
            ['user_id', 'reactable_type', 'reactable_id'],
            ['value'],
        );
    }
}
