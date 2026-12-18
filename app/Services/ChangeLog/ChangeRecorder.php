<?php

namespace App\Services\ChangeLog;

use App\Actions\Content\ApplySnapshot;
use App\Contracts\Content\Snapshotable;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Exceptions\ChangeSetFull;
use App\Models\Article;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Writes the change log: every record a programmatic step creates or updates
 * gets an entry with its state before and after, stored in the same
 * transaction as the change itself. A step that throws leaves no entry and
 * no change.
 */
class ChangeRecorder
{
    /** Most entries one set can hold. */
    public const int MAX_ENTRIES = 50;

    public function __construct(private readonly ContentSnapshots $snapshots) {}

    /**
     * Start a set of changes made by the program.
     */
    public function open(
        User $actor,
        ChangeSetSource $source,
        ?string $summary = null,
        ?string $conversationId = null,
        ?ChangeSet $reverts = null,
    ): ChangeSet {
        return ChangeSet::query()->create([
            'user_id' => $actor->id,
            'conversation_id' => $conversationId,
            'source' => $source,
            'status' => ChangeSetStatus::Open,
            'summary' => $summary,
            'reverts_change_set_id' => $reverts?->id,
        ]);
    }

    /**
     * Record a record created by the given step.
     *
     * @param  callable(): Model  $create  Returns the created record.
     */
    public function create(ChangeSet $set, callable $create): Model
    {
        return DB::transaction(function () use ($set, $create): Model {
            $this->refuseFullSet($set);

            $created = $this->supported($create());
            $stored = $this->fresh($created);

            $this->store($set, $stored, ChangeOperation::Create, null, $this->snapshot($stored));

            return $created;
        });
    }

    /**
     * Record a record updated by the given step; a step that changed no
     * content gets no entry.
     *
     * @param  callable(): Model  $update  Returns the updated record.
     */
    public function update(ChangeSet $set, Model $record, callable $update): Model
    {
        return DB::transaction(function () use ($set, $record, $update): Model {
            $this->refuseFullSet($set);

            $before = $this->snapshot($this->fresh($this->supported($record)));

            $updated = $this->supported($update());
            $after = $this->snapshot($this->fresh($updated));

            if (ApplySnapshot::changedFields($before, $after) !== []) {
                $this->store($set, $updated, ChangeOperation::Update, $before, $after);
            }

            return $updated;
        });
    }

    /**
     * The state of a record as the change log stores it: its content
     * snapshot and whether visitors can see the record.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Model $record): array
    {
        $supported = $this->supported($record);

        return [
            ...$this->snapshots->capture($supported),
            '_visibility' => $this->visibility($supported),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function store(ChangeSet $set, Model $record, ChangeOperation $operation, ?array $before, array $after): void
    {
        ChangeEntry::query()->create([
            'change_set_id' => $set->id,
            'position' => $this->nextPosition($set),
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'operation' => $operation,
            'before' => $before,
            'after' => $after,
        ]);
    }

    /**
     * The first entry of a set is position 0; every next one follows the
     * last stored entry.
     */
    private function nextPosition(ChangeSet $set): int
    {
        $last = $set->entries()->max('position');

        return $last === null ? 0 : (int) $last + 1;
    }

    private function refuseFullSet(ChangeSet $set): void
    {
        if ($set->entries()->count() >= self::MAX_ENTRIES) {
            throw new ChangeSetFull(sprintf('A change set holds at most %d entries.', self::MAX_ENTRIES));
        }
    }

    /**
     * The record types the change log keeps.
     *
     * @return Page|Article|(Snapshotable&Model)
     */
    private function supported(Model $record): Page|Article|(Snapshotable&Model)
    {
        return match (true) {
            $record instanceof Page,
            $record instanceof Article,
            $record instanceof Service,
            $record instanceof Faq,
            $record instanceof MenuItem,
            $record instanceof HomeSection => $record,
            default => throw new InvalidArgumentException(
                sprintf('The change log does not record changes of %s.', $record::class),
            ),
        };
    }

    /**
     * The stored record behind a model instance: a step may work on its own
     * copy of it, and a page or an article may be in the trash.
     *
     * @return Page|Article|(Snapshotable&Model)
     */
    private function fresh(Page|Article|(Snapshotable&Model) $record): Page|Article|(Snapshotable&Model)
    {
        if ($record instanceof Page || $record instanceof Article) {
            return $record::withTrashed()->whereKey($record->getKey())->firstOrFail();
        }

        return $record::query()->whereKey($record->getKey())->firstOrFail();
    }

    private function visibility(Page|Article|(Snapshotable&Model) $record): string
    {
        return match (true) {
            $record instanceof Page, $record instanceof Article => $record->trashed() ? 'trashed' : 'live',
            $record instanceof Service, $record instanceof Faq => $record->published ? 'visible' : 'hidden',
            $record instanceof HomeSection => $record->enabled ? 'visible' : 'hidden',
            default => 'visible',
        };
    }
}
