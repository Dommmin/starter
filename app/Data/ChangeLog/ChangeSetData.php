<?php

namespace App\Data\ChangeLog;

use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One recorded run of programmatic content changes with its steps, without
 * the content they stored.
 */
#[TypeScript]
class ChangeSetData extends Data
{
    /**
     * @param  list<ChangeEntryData>  $entries  In the order the steps were applied.
     */
    public function __construct(
        public int $id,
        public ChangeSetSource $source,
        public ChangeSetStatus $status,
        public ?string $summary,
        public ?string $createdAt,
        public ?string $undoneAt,
        public array $entries,
    ) {}

    public static function fromSet(ChangeSet $set): self
    {
        return new self(
            id: $set->id,
            source: $set->source,
            status: $set->status,
            summary: $set->summary,
            createdAt: $set->created_at?->toIso8601String(),
            undoneAt: $set->undone_at?->toIso8601String(),
            entries: array_values($set->entries()->get()
                ->map(fn (ChangeEntry $entry): ChangeEntryData => ChangeEntryData::fromEntry($entry))
                ->all()),
        );
    }
}
