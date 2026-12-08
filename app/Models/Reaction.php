<?php

namespace App\Models;

use App\Enums\ReactionTarget;
use Database\Factories\ReactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One account's like (1) or dislike (-1) of an article or a comment.
 *
 * @property int $id
 * @property int $user_id
 * @property ReactionTarget $reactable_type
 * @property int $reactable_id
 * @property int $value
 */
#[Fillable(['user_id', 'reactable_type', 'reactable_id', 'value'])]
class Reaction extends Model
{
    /** @use HasFactory<ReactionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reactable_type' => ReactionTarget::class,
            'reactable_id' => 'integer',
            'value' => 'integer',
        ];
    }
}
