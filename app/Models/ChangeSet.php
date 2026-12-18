<?php

namespace App\Models;

use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ChangeSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One recorded run of programmatic content changes, with its entries in the
 * order they were applied.
 *
 * @property int $id
 * @property int|null $user_id The author of the changes; only they see and undo the set.
 * @property string|null $conversation_id
 * @property ChangeSetSource $source
 * @property ChangeSetStatus $status
 * @property string|null $summary
 * @property int|null $reverts_change_set_id
 * @property CarbonImmutable|null $undone_at
 * @property int|null $undone_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 * @property-read ChangeSet|null $reverts
 * @property-read Collection<int, ChangeEntry> $entries
 */
#[Fillable(['user_id', 'conversation_id', 'source', 'status', 'summary', 'reverts_change_set_id', 'undone_at', 'undone_by'])]
class ChangeSet extends Model
{
    /** @use HasFactory<ChangeSetFactory> */
    use HasFactory;

    /**
     * @return HasMany<ChangeEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(ChangeEntry::class)->orderBy('position');
    }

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
    public function reverts(): BelongsTo
    {
        return $this->belongsTo(ChangeSet::class, 'reverts_change_set_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ChangeSetSource::class,
            'status' => ChangeSetStatus::class,
            'undone_at' => 'immutable_datetime',
        ];
    }
}
