<?php

namespace App\Models;

use App\Enums\ChatRunStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ChatMessageRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The state of one chat message being answered by the assistant. The prompt
 * and the answer stay in the conversation tables of laravel/ai.
 *
 * @property int $id
 * @property string $conversation_id
 * @property int $user_id
 * @property int|null $change_set_id
 * @property ChatRunStatus $status
 * @property string|null $error Error code, never the message content.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read ChangeSet|null $changeSet
 */
#[Fillable(['conversation_id', 'user_id', 'change_set_id', 'status', 'error'])]
class ChatMessageRun extends Model
{
    /** @use HasFactory<ChatMessageRunFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<ChangeSet, $this>
     */
    public function changeSet(): BelongsTo
    {
        return $this->belongsTo(ChangeSet::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChatRunStatus::class,
        ];
    }
}
