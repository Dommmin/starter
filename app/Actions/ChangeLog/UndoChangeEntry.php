<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\ApplySnapshot;
use App\Actions\Content\DeleteArticle;
use App\Actions\Content\DeletePage;
use App\Actions\Content\ManageTrashedContent;
use App\Actions\Settings\UpdateSiteSettings;
use App\Contracts\Content\Snapshotable;
use App\Data\ChangeLog\UndoOutcomeData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetSource;
use App\Enums\ChangeSetStatus;
use App\Enums\PublicationStatus;
use App\Exceptions\SiteSettingsConflict;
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
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Content\ContentSnapshots;
use App\Support\Audit\AuditSubjectLinks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Bring one recorded step back: an update gets the state it had before the
 * step, a created record is hidden (a page or an article goes to the trash,
 * a menu item is hidden as well).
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
        private readonly ManageTrashedContent $trashed,
        private readonly UpdateSiteSettings $updateSiteSettings,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  ChangeSet|null  $undoSet  The set the undo is recorded in; without one the undo opens its own set.
     */
    public function handle(ChangeEntry $entry, User $actor, ?ChangeSet $undoSet = null, bool $force = false): UndoOutcomeData
    {
        // The controller authorizes the request; the action never undoes a
        // step of another user's set on its own.
        $entrySet = $entry->changeSet()->firstOrFail();

        if ($actor->cannot('undo', $entrySet)) {
            throw new AuthorizationException;
        }

        if (AuditSubjectLinks::isSiteSettings($entry->subject_type)) {
            return DB::transaction(fn (): UndoOutcomeData => $this->undoSiteSettings($entry, $entrySet, $actor, $undoSet, $force));
        }

        return DB::transaction(function () use ($entry, $actor, $undoSet, $force, $entrySet): UndoOutcomeData {
            $refusal = $this->refusal($entry, $actor);

            if ($refusal !== null) {
                return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => $refusal]], null);
            }

            $record = $this->record($entry);

            if ($record === null) {
                return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => 'missing']], null);
            }

            $current = $this->recorder->snapshot($record);
            $target = $this->target($entry, $record, $current);

            // A created record a person already hid or trashed is in the
            // state the undo aims at: nothing to change, nothing to conflict
            // with. The step is done, and no entry is recorded for it.
            if ($entry->operation === ChangeOperation::Create && ($current['_visibility'] ?? null) === ($target['_visibility'] ?? null)) {
                $entry->forceFill(['undone_at' => now()])->save();

                if ($undoSet === null) {
                    $this->audit->handle(AuditAction::ChangeSetUndone, $entry->changeSet, $actor, [
                        'undone' => RecordAuditEvent::change(null, 1),
                        'skipped' => RecordAuditEvent::change(null, 0),
                    ]);
                }

                return new UndoOutcomeData([$entry->id], [], [], $undoSet?->id);
            }

            $fields = $this->conflicts($entry, $record, $current, $entrySet->status === ChangeSetStatus::Published && ($entry->after['_published_by_set'] ?? false) === true);

            if ($fields !== [] && ! $force) {
                return new UndoOutcomeData([], [['entryId' => $entry->id, 'fields' => $fields]], [], null);
            }

            $set = $undoSet ?? $this->recorder->open($actor, ChangeSetSource::Undo, null, null, $entry->changeSet);

            $this->revert($record, $target, $set, $actor);

            $entry->forceFill(['undone_at' => now()])->save();
            $this->close($set, $undoSet);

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
     * Bring a proposal of site settings back. The proposal of an open set was
     * never applied, so there is nothing to restore: the entry is only
     * marked. A published one restores the values it started from, unless a
     * person changed a field after it (a conflict, restored only with
     * `$force`). The restore is recorded in the undo set as an entry of its
     * own, so it can be undone the same way.
     */
    private function undoSiteSettings(ChangeEntry $entry, ChangeSet $entrySet, User $actor, ?ChangeSet $undoSet, bool $force): UndoOutcomeData
    {
        if ($entry->undone_at !== null) {
            return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => 'already undone']], null);
        }

        if ($entry->pruned_at !== null) {
            return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => 'pruned']], null);
        }

        if ($actor->cannot('update', SiteSetting::class)) {
            return new UndoOutcomeData([], [], [['entryId' => $entry->id, 'reason' => 'forbidden']], null);
        }

        // A proposal reached the settings only when the publish marked the
        // entry as published (an entry in conflict or refused never did), or
        // when it is a step of an undo set, which is applied at once.
        $applied = ($entry->after['_published_by_set'] ?? false) === true || $entrySet->source === ChangeSetSource::Undo;
        $before = $this->settingsValues($entry->before);
        $after = $this->settingsValues($entry->after);
        $setId = null;

        if ($applied) {
            // Only what the step really changed is restored or checked.
            $keys = array_values(array_filter(
                array_keys($before),
                fn (string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null),
            ));
            $before = Arr::only($before, $keys);

            // The check runs under the row lock of the write: a manual save
            // between the two can never be overwritten. Everything the step
            // did (the undo set, the recorded entry) rolls back on a conflict.
            try {
                $setId = DB::transaction(function () use ($entry, $actor, $undoSet, $before, $after, $force): int {
                    $set = $undoSet ?? $this->recorder->open($actor, ChangeSetSource::Undo, null, null, $entry->changeSet);

                    if ($before !== []) {
                        $settings = SiteSetting::query()->find(SiteSetting::SINGLETON_ID) ?? new SiteSetting;

                        // Recorded first: the entry keeps the values that are live now.
                        $this->recorder->propose($set, $settings, $before);
                        $this->updateSiteSettings->updateFields($before, $actor, $force ? null : Arr::only($after, array_keys($before)));
                    }

                    $this->close($set, $undoSet);

                    return $set->id;
                });
            } catch (SiteSettingsConflict $conflict) {
                return new UndoOutcomeData([], [['entryId' => $entry->id, 'fields' => $conflict->fields]], [], null);
            }
        }

        $entry->forceFill(['undone_at' => now()])->save();

        if ($undoSet === null) {
            $this->audit->handle(AuditAction::ChangeSetUndone, $entry->changeSet, $actor, [
                'undone' => RecordAuditEvent::change(null, 1),
                'skipped' => RecordAuditEvent::change(null, 0),
            ]);
        }

        return new UndoOutcomeData([$entry->id], [], [], $setId ?? $undoSet?->id);
    }

    /**
     * The undo set a single undo opened is closed at once: nothing in it is
     * a draft to publish, so it must not stay `open` in the lists. A set the
     * caller passed in is closed by the caller after the last step.
     */
    private function close(ChangeSet $set, ?ChangeSet $undoSet): void
    {
        if ($undoSet === null) {
            $set->forceFill(['status' => ChangeSetStatus::Published])->save();
        }
    }

    /**
     * The setting values of a stored state, without the bookkeeping keys.
     *
     * @param  array<string, mixed>|null  $state
     * @return array<string, string|null>
     */
    private function settingsValues(?array $state): array
    {
        return Arr::where($state ?? [], fn (mixed $value, string|int $key): bool => ! str_starts_with((string) $key, '_'));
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

        $record = $this->record($entry);

        if ($record === null) {
            return 'missing';
        }

        $current = $this->recorder->snapshot($record);

        foreach ($this->abilities($entry, $record, $current, $this->target($entry, $record, $current)) as $ability) {
            if ($actor->cannot($ability, $record)) {
                return 'forbidden';
            }
        }

        return null;
    }

    /**
     * What the undo does to the record, as the abilities the person needs:
     * `delete` for a page or an article that goes to the trash, `restore`
     * for one that comes back from the trash, `update` for content and for
     * a visibility flag.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $target
     * @return list<string>
     */
    private function abilities(ChangeEntry $entry, Page|Article|(Snapshotable&Model) $record, array $current, array $target): array
    {
        $abilities = [];

        if ($this->changesContent($record, $current, $target)) {
            $abilities[] = 'update';
        }

        if ($record instanceof Page || $record instanceof Article) {
            $now = $current['_visibility'] ?? null;
            $aim = $target['_visibility'] ?? null;

            if ($aim === 'trashed' && $now !== 'trashed') {
                $abilities[] = 'delete';
            } elseif ($aim === 'live' && $now === 'trashed') {
                $abilities[] = 'restore';
            }
        }

        return $abilities === [] ? ['update'] : $abilities;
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
     * changed when its content moved on; a menu item also when sub-items
     * exist under it, whoever created them, because hiding the item would
     * hide them as well.
     *
     * @param  array<string, mixed>  $current
     * @return list<string>
     */
    private function conflicts(ChangeEntry $entry, Page|Article|(Snapshotable&Model) $record, array $current, bool $publishedBySet): array
    {
        $after = $entry->after ?? [];

        if ($entry->operation === ChangeOperation::Update) {
            return array_values(array_intersect(
                ApplySnapshot::changedFields($after, $current),
                ApplySnapshot::changedFields($entry->before ?? [], $after),
            ));
        }

        // The record moved on since the step: the undo would hide what the
        // person decided to show, or replace what they wrote.
        $fields = ApplySnapshot::changedFields($after, $current);

        if ($record instanceof MenuItem && $record->children()->exists()) {
            $fields[] = 'children';
        }

        // A page this set published itself is public because of the step,
        // not because of a later change of a person.
        if (($record instanceof Page || $record instanceof Article)
            && ! $publishedBySet
            && $this->hasPublishedTranslation($record)) {
            $fields[] = 'status';
        }

        return array_values(array_unique($fields));
    }

    /**
     * A translation a person made public is not part of the snapshot, so a
     * created page or article with one is never trashed in silence.
     */
    private function hasPublishedTranslation(Page|Article $record): bool
    {
        $scope = $record instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE;

        return $record->translations()
            ->withoutGlobalScope($scope)
            ->where('status', PublicationStatus::Published->value)
            ->exists();
    }

    /**
     * The state the record goes back to: what it holds now with the fields
     * the step changed laid over it, or the record as it is with a created
     * record hidden. What the step never touched stays as the person left
     * it, also a visibility change made after the step.
     *
     * @param  array<string, mixed>  $current
     * @return array<string, mixed>
     */
    private function target(ChangeEntry $entry, Page|Article|(Snapshotable&Model) $record, array $current): array
    {
        if ($entry->operation === ChangeOperation::Create) {
            return [...$current, '_visibility' => $this->hiddenVisibility($record)];
        }

        $before = $entry->before ?? [];

        return $this->overlay($current, $before, ApplySnapshot::changedFields($before, $entry->after ?? []));
    }

    /**
     * Lay the values the step started from over the current state, one
     * flattened key at a time: `translations.<locale>.<field>` for the text
     * of a language, `sections` as a whole, the name of the key for
     * everything else. A language the step added is removed again.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $before
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function overlay(array $current, array $before, array $fields): array
    {
        $merged = $current;

        foreach ($fields as $field) {
            if (! str_starts_with($field, 'translations.')) {
                $merged[$field] = $before[$field] ?? null;

                continue;
            }

            [, $locale, $key] = explode('.', $field, 3);
            $stored = $before['translations'][$locale] ?? null;

            if (! is_array($stored)) {
                unset($merged['translations'][$locale]);

                continue;
            }

            $merged['translations'][$locale][$key] = $stored[$key] ?? null;
        }

        return $merged;
    }

    /**
     * Whether the undo writes content on the record. The content of a page or
     * an article in the trash is left as the person left it, unless the undo
     * brings the record back to the live state.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $target
     */
    private function changesContent(Page|Article|(Snapshotable&Model) $record, array $current, array $target): bool
    {
        if (array_diff(ApplySnapshot::changedFields($current, $target), ['_visibility']) === []) {
            return false;
        }

        return ! (($record instanceof Page || $record instanceof Article)
            && $record->trashed()
            && ($target['_visibility'] ?? null) !== 'live');
    }

    private function hiddenVisibility(Page|Article|(Snapshotable&Model) $record): string
    {
        return $record instanceof Page || $record instanceof Article ? 'trashed' : 'hidden';
    }

    /**
     * Put the target state on the record and record the undo in the set. Every
     * change happens inside the step of the recorder, so the set stores the
     * state before and after it.
     *
     * @param  array<string, mixed>  $target
     */
    private function revert(Page|Article|(Snapshotable&Model) $record, array $target, ChangeSet $set, User $actor): void
    {
        $this->recorder->update($set, $record, function () use ($record, $target, $actor): Page|Article|(Snapshotable&Model) {
            $current = $this->fresh($record);

            // The replaced content stays in the history of the record, as
            // when a version is restored.
            $this->snapshots->record($current, $actor->id, Arr::except($this->recorder->snapshot($current), ['_visibility']));

            $this->applyContent($current, $target, $actor);
            $this->applyVisibility($this->fresh($record), $target['_visibility'] ?? null, $actor);

            return $this->fresh($record);
        });
    }

    /**
     * The content of a record in the trash is invisible to ApplySnapshot, so
     * the record comes back first, and only when the undo aims at the live
     * state. Otherwise the content stays as the person left it.
     *
     * @param  array<string, mixed>  $target
     */
    private function applyContent(Page|Article|(Snapshotable&Model) $record, array $target, User $actor): void
    {
        if (! $this->changesContent($record, $this->recorder->snapshot($record), $target)) {
            return;
        }

        if (($record instanceof Page || $record instanceof Article) && $record->trashed()) {
            $this->restoreFromTrash($record, $actor);
            $record = $this->fresh($record);
        }

        $this->apply->handle($record, $target, $actor);
    }

    private function restoreFromTrash(Page|Article $record, User $actor): void
    {
        $scope = $record instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE;

        $record->load(['translations' => fn ($query) => $query->withoutGlobalScope($scope)]);

        $this->trashed->restore($record, $actor);
    }

    private function applyVisibility(Page|Article|(Snapshotable&Model) $record, mixed $visibility, User $actor): void
    {
        if ($record instanceof Page || $record instanceof Article) {
            if ($visibility === 'trashed' && ! $record->trashed()) {
                $record instanceof Page
                    ? $this->deletePage->handle($record, $actor)
                    : $this->deleteArticle->handle($record, $actor);
            } elseif ($visibility === 'live' && $record->trashed()) {
                $this->restoreFromTrash($record, $actor);
            }

            return;
        }

        match (true) {
            $record instanceof Service, $record instanceof Faq => $this->setFlag($record, 'published', $visibility === 'visible'),
            $record instanceof HomeSection => $this->setFlag($record, 'enabled', $visibility === 'visible'),
            $record instanceof MenuItem => $this->setFlag($record, 'hidden', $visibility === 'hidden'),
            default => null,
        };
    }

    /**
     * @param  Service|Faq|HomeSection|MenuItem  $record
     */
    private function setFlag(Model $record, string $field, bool $value): void
    {
        if ($record->getAttribute($field) !== $value) {
            $record->forceFill([$field => $value])->save();
        }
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
