<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Enums\ChangeOperation;
use Carbon\CarbonImmutable;
use Database\Factories\ChangeEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One record changed by a change set, with the state of its fields before and
 * after the change.
 *
 * @property int $id
 * @property int $change_set_id
 * @property int $position Order of the entry inside its set.
 * @property string $subject_type
 * @property int $subject_id
 * @property ChangeOperation $operation
 * @property array<string, mixed>|null $before Null for a created record and after pruning.
 * @property array<string, mixed>|null $after Null after pruning.
 * @property CarbonImmutable|null $undone_at
 * @property CarbonImmutable|null $pruned_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Model|null $subject
 * @property-read ChangeSet $changeSet
 */
#[Fillable(['change_set_id', 'position', 'subject_type', 'subject_id', 'operation', 'before', 'after', 'undone_at', 'pruned_at'])]
class ChangeEntry extends Model
{
    /** @use HasFactory<ChangeEntryFactory> */
    use HasFactory;

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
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
            'position' => 'integer',
            'operation' => ChangeOperation::class,
            'before' => JsonArray::class,
            'after' => JsonArray::class,
            'undone_at' => 'immutable_datetime',
            'pruned_at' => 'immutable_datetime',
        ];
    }
}
