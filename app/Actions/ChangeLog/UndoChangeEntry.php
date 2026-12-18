<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\ApplySnapshot;
use App\Actions\Content\DeleteArticle;
use App\Actions\Content\DeletePage;
use App\Actions\Content\ManageTrashedContent;
use App\Actions\Navigation\DeleteMenuItem;
use App\Contracts\Content\Snapshotable;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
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
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Content\ContentSnapshots;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

/**
 * Bring one recorded step back: an update gets the state it had before the
 * step, a created record is hidden (a page or an article goes to the trash,
 * a menu item the program created is deleted).
 *
 * A record a person changed after the step is never overwritten in silence:
 * the entry is reported as a conflict with the fields that differ, and only
 * an explicit `$force` restores the state of the step anyway. Every undo is
 * itself recorded, so it can be undone the same way.
 */
class UndoChangeEntry
{
    public function __construct(
        private readonly ChangeRecorder $recorder,
        private readonly ApplySnapshot $apply,
        private readonly ContentSnapshots $snapshots,
        private readonly DeletePage $deletePage,
        private readonly DeleteArticle $deleteArticle,
        private readonly DeleteMenuItem $deleteMenuItem,
        private readonly ManageTrashedContent $trashed,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  ChangeSet|null  $undoSet  The set the undo is recorded in; without one the undo opens its own set.
     */
    public function handle(ChangeEntry $entry, User $actor, ?ChangeSet $undoSet = null, bool $force = false): UndoOutcomeData
    {
        return DB::transaction(function () use ($entry, $actor, $undoSet, $force): UndoOutcomeData {
            $refusal = $this->refusal($entry, $actor);

            if ($refusal !== null) {
                return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => $refusal]], null);
            }

            $record = $this->record($entry);
            $current = $this->recorder->snapshot($record);
            $fields = $this->conflicts($entry, $record, $current);

            if ($fields !== [] && ! $force) {
                return new UndoOutcomeData([], [['entryId' => $entry->id, 'fields' => $fields]], [], null);
            }

            $set = $undoSet ?? $this->recorder->open($actor, ChangeSetSource::Undo, null, null, $entry->changeSet);

            if ($record instanceof MenuItem && $entry->operation === ChangeOperation::Create) {
                $this->deleteCreatedMenuItem($entry, $record, $set, $actor);
            } else {
                $this->revert($record, $this->target($entry, $record), $set, $actor);
            }

            $entry->forceFill(['undone_at' => now()])->save();

            if ($undoSet === null) {
                $this->audit->handle(AuditAction::ChangeSetUndone, $entry->changeSet, $actor, [
                    'undone' => RecordAuditEvent::change(null, 1),
                    'skipped' => RecordAuditEvent::change(null, 0),
                ]);
            }

            return new UndoOutcomeData([$entry->id], [], [], $set->id);
        });
    }

    /**
     * Why the entry cannot be undone at all, whatever the record holds now.
     */
    private function refusal(ChangeEntry $entry, User $actor): ?string
    {
        if ($entry->undone_at !== null) {
            return 'already undone';
        }

        if ($entry->pruned_at !== null) {
            return 'pruned';
        }

        if (($entry->after['_visibility'] ?? null) === 'deleted') {
            return 'deleted';
        }

        $record = $this->record($entry);

        if ($record === null) {
            return 'missing';
        }

        return $actor->cannot('update', $record) ? 'forbidden' : null;
    }

    /**
     * The record of the entry, also when a page or an article is in the
     * trash; null when it no longer exists or is not a type of the change log.
     *
     * @return Page|Article|(Snapshotable&Model)|null
     */
    private function record(ChangeEntry $entry): Page|Article|(Snapshotable&Model)|null
    {
        $class = Relation::getMorphedModel($entry->subject_type) ?? $entry->subject_type;

        return match ($class) {
            Page::class => Page::withTrashed()->whereKey($entry->subject_id)->first(),
            Article::class => Article::withTrashed()->whereKey($entry->subject_id)->first(),
            Service::class => Service::query()->whereKey($entry->subject_id)->first(),
            Faq::class => Faq::query()->whereKey($entry->subject_id)->first(),
            MenuItem::class => MenuItem::query()->whereKey($entry->subject_id)->first(),
            HomeSection::class => HomeSection::query()->whereKey($entry->subject_id)->first(),
            default => null,
        };
    }

    /**
     * Fields the step changed that differ from what the record holds now:
     * the step would overwrite a newer change. A created record counts as
     * changed when its content moved on; a menu item also when a person
     * added sub-items under it.
     *
     * @param  array<string, mixed>  $current
     * @return list<string>
     */
    private function conflicts(ChangeEntry $entry, Page|Article|(Snapshotable&Model) $record, array $current): array
    {
        $after = $entry->after ?? [];

        if ($entry->operation === ChangeOperation::Update) {
            return array_values(array_intersect(
                ApplySnapshot::changedFields($after, $current),
                ApplySnapshot::changedFields($entry->before ?? [], $after),
            ));
        }

        $fields = array_values(array_diff(ApplySnapshot::changedFields($after, $current), ['_visibility']));

        if ($record instanceof MenuItem && $this->hasForeignChildren($entry, $record)) {
            $fields[] = 'children';
        }

        return $fields;
    }

    /**
     * Sub-items a person added under the menu item the step created.
     */
    private function hasForeignChildren(ChangeEntry $entry, MenuItem $record): bool
    {
        $createdBySet = ChangeEntry::query()
            ->where('change_set_id', $entry->change_set_id)
            ->where('operation', ChangeOperation::Create)
            ->where('subject_type', $record->getMorphClass())
            ->pluck('subject_id')
            ->all();

        return MenuItem::query()
            ->where('parent_id', $record->getKey())
            ->whereNotIn('id', $createdBySet)
            ->exists();
    }

    /**
     * The state the record goes back to: the state before an update, or the
     * state after a creation with the record hidden.
     *
     * @return array<string, mixed>
     */
    private function target(ChangeEntry $entry, Page|Article|(Snapshotable&Model) $record): array
    {
        if ($entry->operation === ChangeOperation::Update) {
            return $entry->before ?? [];
        }

        return [...($entry->after ?? []), '_visibility' => $this->hiddenVisibility($record)];
    }

    private function hiddenVisibility(Page|Article|(Snapshotable&Model) $record): string
    {
        return $record instanceof Page || $record instanceof Article ? 'trashed' : 'hidden';
    }

    /**
     * Put the target state on the record and record the undo in the set.
     *
     * @param  array<string, mixed>  $target
     */
    private function revert(Page|Article|(Snapshotable&Model) $record, array $target, ChangeSet $set, User $actor): void
    {
        // A page or an article in the trash hides its own content from every
        // snapshot, so it comes back first when the target is the live state.
        if (($record instanceof Page || $record instanceof Article) && $record->trashed() && ($target['_visibility'] ?? null) === 'live') {
            $this->restoreFromTrash($record, $actor);
        }

        $this->recorder->update($set, $record, function () use ($record, $target, $actor): Page|Article|(Snapshotable&Model) {
            $current = $this->fresh($record);

            // The replaced content stays in the history of the record, as
            // when a version is restored.
            $this->snapshots->record($current, $actor->id);

            if (array_diff(ApplySnapshot::changedFields($this->recorder->snapshot($current), $target), ['_visibility']) !== []) {
                $this->apply->handle($current, $target, $actor);
            }

            $this->applyVisibility($this->fresh($record), $target['_visibility'] ?? null, $actor);

            return $this->fresh($record);
        });
    }

    private function restoreFromTrash(Page|Article $record, User $actor): void
    {
        $scope = $record instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE;

        $record->load(['translations' => fn ($query) => $query->withoutGlobalScope($scope)]);

        $this->trashed->restore($record, $actor);
    }

    private function applyVisibility(Page|Article|(Snapshotable&Model) $record, mixed $visibility, User $actor): void
    {
        match (true) {
            $record instanceof Page => $visibility === 'trashed' && ! $record->trashed() ? $this->deletePage->handle($record, $actor) : null,
            $record instanceof Article => $visibility === 'trashed' && ! $record->trashed() ? $this->deleteArticle->handle($record, $actor) : null,
            $record instanceof Service, $record instanceof Faq => $this->setFlag($record, 'published', $visibility === 'visible'),
            $record instanceof HomeSection => $this->setFlag($record, 'enabled', $visibility === 'visible'),
            default => null,
        };
    }

    /**
     * @param  Service|Faq|HomeSection  $record
     */
    private function setFlag(Model $record, string $field, bool $value): void
    {
        if ($record->getAttribute($field) !== $value) {
            $record->forceFill([$field => $value])->save();
        }
    }

    /**
     * A menu item has no hidden state: the item the program created is
     * deleted, and the undo is recorded in the set by hand because the
     * record is gone afterwards.
     */
    private function deleteCreatedMenuItem(ChangeEntry $entry, MenuItem $record, ChangeSet $set, User $actor): void
    {
        $this->deleteMenuItem->handle($record, $actor);

        ChangeEntry::query()->create([
            'change_set_id' => $set->id,
            'position' => $this->nextPosition($set),
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'operation' => ChangeOperation::Update,
            'before' => $entry->after,
            'after' => ['_visibility' => 'deleted'],
        ]);
    }

    private function nextPosition(ChangeSet $set): int
    {
        $last = $set->entries()->max('position');

        return $last === null ? 0 : (int) $last + 1;
    }

    /**
     * The stored record behind a model instance; a page or an article may be
     * in the trash.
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
}
