<?php

namespace App\Services\ChangeLog;

use App\Actions\Content\ApplySnapshot;
use App\Contracts\Content\Snapshotable;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Support\Assistant\SiteSettingsProposal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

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
            $this->refuseClosedSet($set);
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
     * @param  bool  $bypassLimit  Records bookkeeping of a publish into a set the chat already filled. Only the publish and the discard of a set may use it.
     */
    public function update(ChangeSet $set, Model $record, callable $update, bool $bypassLimit = false): Model
    {
        return DB::transaction(function () use ($set, $record, $update, $bypassLimit): Model {
            $this->refuseClosedSet($set);

            if (! $bypassLimit) {
                $this->refuseFullSet($set);
            }

            $before = $this->snapshot($this->fresh($this->supported($record)));

            $updated = $this->supported($update());

            // A step that hands back another record would store its states
            // under the wrong key, and a later undo would write them on a
            // record the step never touched.
            if ($updated::class !== $record::class || ! $updated->is($record)) {
                throw new LogicException(sprintf(
                    'The step must return the record it was given (%s #%s), got %s #%s.',
                    $record::class,
                    (string) $record->getKey(),
                    $updated::class,
                    (string) $updated->getKey(),
                ));
            }

            $after = $this->snapshot($this->fresh($updated));

            if (ApplySnapshot::changedFields($before, $after) !== []) {
                $this->store($set, $updated, ChangeOperation::Update, $before, $after);
            }

            return $updated;
        });
    }

    /**
     * Record a proposal to change site settings. Nothing is written to the
     * settings: the entry holds the live values of the proposed keys as
     * `before` and the proposal as `after`, and the settings change only
     * when the set is published. A set holds one settings entry; a later
     * proposal merges its keys into it, keeping the values the first
     * proposal of each key started from.
     *
     * @param  array<string, string|null>  $changes  Proposed values by flat key (see SiteSettingsProposal).
     *
     * @throws InvalidArgumentException When a key is not on the allowed list.
     */
    public function propose(ChangeSet $set, SiteSetting $settings, array $changes): ChangeEntry
    {
        foreach (array_keys($changes) as $key) {
            if (! SiteSettingsProposal::isAllowed((string) $key)) {
                throw new InvalidArgumentException(sprintf('The setting "%s" is not on the list the assistant may change.', $key));
            }
        }

        return DB::transaction(function () use ($set, $settings, $changes): ChangeEntry {
            $this->refuseClosedSet($set);

            $entry = $set->entries()
                ->where('subject_type', $settings->getMorphClass())
                ->where('subject_id', SiteSetting::SINGLETON_ID)
                ->whereNull('undone_at')
                ->first();

            if ($entry === null) {
                $this->refuseFullSet($set);

                $entry = ChangeEntry::query()->create([
                    'change_set_id' => $set->id,
                    'position' => $this->nextPosition($set),
                    'subject_type' => $settings->getMorphClass(),
                    'subject_id' => SiteSetting::SINGLETON_ID,
                    'operation' => ChangeOperation::Update,
                    'before' => [],
                    'after' => [],
                ]);
            }

            $before = $entry->before ?? [];
            $new = array_values(array_diff(array_keys($changes), array_keys($before)));

            $entry->forceFill([
                'before' => [...$before, ...SiteSettingsProposal::values($settings, $new)],
                'after' => [...($entry->after ?? []), ...$changes],
            ])->save();

            return $entry;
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
            ...$this->capture($supported),
            '_visibility' => $this->visibility($supported),
        ];
    }

    /**
     * The content of a record as the change log stores it. A page or an
     * article in the trash keeps its content in the change log, so its
     * translations are read without the scope that hides the content of a
     * trashed parent; the snapshots of P1 stay as they are.
     *
     * @return array<string, mixed>
     */
    private function capture(Page|Article|(Snapshotable&Model) $record): array
    {
        $snapshot = $this->snapshots->capture($record);

        if (! ($record instanceof Page || $record instanceof Article) || ! $record->trashed()) {
            return $snapshot;
        }

        return [...$snapshot, 'translations' => $this->trashedTranslations($record)];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function trashedTranslations(Page|Article $record): array
    {
        $scope = $record instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE;

        $translations = [];

        foreach ($record->translations()->withoutGlobalScope($scope)->orderBy('locale')->get() as $translation) {
            $translations[$translation->locale] = [
                'title' => $translation->title,
                'meta_description' => $translation->meta_description,
                'body' => $translation->body,
                'body_markdown' => $translation->body_markdown,
                ...($record instanceof Article ? ['excerpt' => $translation->getAttribute('excerpt')] : []),
            ];
        }

        return $translations;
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

    /**
     * A published or discarded set is closed: a step of a chat message that
     * is still running must not write into it.
     */
    private function refuseClosedSet(ChangeSet $set): void
    {
        $open = ChangeSet::query()
            ->whereKey($set->getKey())
            ->where('status', ChangeSetStatus::Open->value)
            ->exists();

        if (! $open) {
            throw new ChangeSetClosed('The change set is no longer open.');
        }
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
            $record instanceof MenuItem => $record->hidden ? 'hidden' : 'visible',
            default => 'visible',
        };
    }
}
