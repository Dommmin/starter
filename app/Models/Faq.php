<?php

namespace App\Models;

use App\Contracts\Content\Snapshotable;
use Carbon\CarbonImmutable;
use Database\Factories\FaqFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Faq managed in the administration panel.
 *
 * @property int $id
 * @property string $question
 * @property string $answer
 * @property string|null $locale Null: shown in every public locale.
 * @property int|null $position
 * @property bool $published
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['question', 'answer', 'locale', 'position', 'published'])]
class Faq extends Model implements Snapshotable
{
    /** @use HasFactory<FaqFactory> */
    use HasFactory;

    /**
     * Content fields of the record; the publication state and the position
     * are not versioned.
     *
     * @var list<string>
     */
    private const array SNAPSHOT_FIELDS = ['question', 'answer', 'locale'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'published' => 'boolean',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toContentSnapshot(): array
    {
        $snapshot = [];
        foreach (self::SNAPSHOT_FIELDS as $field) {
            $snapshot[$field] = $this->getAttribute($field);
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function applyContentSnapshot(array $snapshot): void
    {
        $this->fill(Arr::only($snapshot, self::SNAPSHOT_FIELDS));
    }
}
