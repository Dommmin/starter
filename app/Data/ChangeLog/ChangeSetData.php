<?php

namespace App\Data\ChangeLog;

use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\HomeSection;
use App\Models\User;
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
     * @param  list<array{id: int, type: string, enabled: bool}>  $homeSections  Existing home sections the steps updated, so the card can offer to enable them.
     */
    public function __construct(
        public int $id,
        public ChangeSetSource $source,
        public ChangeSetStatus $status,
        public ?string $summary,
        public ?string $createdAt,
        public ?string $undoneAt,
        public array $entries,
        public array $homeSections = [],
    ) {}

    public static function fromSet(ChangeSet $set, User $viewer): self
    {
        $sectionIds = $set->entries()
            ->where('subject_type', (new HomeSection)->getMorphClass())
            ->where('operation', ChangeOperation::Update->value)
            ->whereNull('undone_at')
            ->whereNull('pruned_at')
            ->pluck('subject_id')
            ->unique()
            ->all();

        return new self(
            id: $set->id,
            source: $set->source,
            status: $set->status,
            summary: $set->summary,
            createdAt: $set->created_at?->toIso8601String(),
            undoneAt: $set->undone_at?->toIso8601String(),
            entries: array_values($set->entries()->get()
                ->map(fn (ChangeEntry $entry): ChangeEntryData => ChangeEntryData::fromEntry($entry, $viewer))
                ->all()),
            homeSections: array_values(HomeSection::query()->whereIn('id', $sectionIds)->orderBy('position')->get()
                ->map(fn (HomeSection $section): array => ['id' => $section->id, 'type' => $section->type->value, 'enabled' => $section->enabled])
                ->all()),
        );
    }
}
