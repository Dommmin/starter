<?php

namespace App\Ai\Tools\Chat\Concerns;

use App\Ai\Tools\Chat\ChatToolContext;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Enums\PublicationStatus;
use App\Models\ChangeEntry;
use App\Services\ChangeLog\ChangeRecorder;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The working copy of a published page or article: a draft duplicate that
 * the tool changes instead of the live record. The entry of the set
 * remembers which record the copy was made from and what that record held.
 *
 * One live record has at most one working copy in a set: a second change of
 * the same live record is written on the copy the set already holds, so the
 * set never carries two copies whose publish would fight over the original.
 */
trait SavesWorkingCopy
{
    public static function workingCopyElsewhereMessage(int $setId): string
    {
        return "To kopia robocza z wcześniejszego zestawu #{$setId}: opublikuj albo odrzuć tamten zestaw przed dalszymi zmianami.";
    }

    public static function originalHasCopyElsewhereMessage(int $setId): string
    {
        return "Ta treść ma kopię roboczą w otwartym zestawie #{$setId}: opublikuj albo odrzuć tamten zestaw przed dalszymi zmianami.";
    }

    /**
     * A record another open set already works on through a working copy is
     * never changed from this set: neither the copy (it would be published
     * as a second live page) nor its original (a second copy would fight
     * over it). Null when the record is free.
     */
    protected function refusalForOtherSets(ChatToolContext $context, Model $record): ?string
    {
        $entries = ChangeEntry::query()
            ->where('change_set_id', '!=', $context->set->id)
            ->where('subject_type', $record->getMorphClass())
            ->where('operation', ChangeOperation::Create->value)
            ->whereHas('changeSet', fn ($query) => $query->where('status', ChangeSetStatus::Open->value))
            ->orderBy('id')
            ->get();

        foreach ($entries as $entry) {
            $original = $entry->after['_working_copy_of'] ?? null;

            if (! is_numeric($original)) {
                continue;
            }

            if ((int) $entry->subject_id === (int) $record->getKey()) {
                return self::workingCopyElsewhereMessage($entry->change_set_id);
            }

            if ((int) $original === (int) $record->getKey()) {
                return self::originalHasCopyElsewhereMessage($entry->change_set_id);
            }
        }

        return null;
    }

    /**
     * The working copy of the live record in the set of the message: made on
     * the first call, changed on every later one.
     *
     * @param  Model  $original  The live page or article.
     * @param  Closure  $duplicate  Makes the draft copy of the live record.
     * @param  Closure  $update  Changes the copy.
     */
    protected function createWorkingCopy(ChatToolContext $context, Model $original, Closure $duplicate, Closure $update): Model
    {
        $recorder = app(ChangeRecorder::class);
        $existing = $this->existingCopy($context, $original);

        if ($existing !== null) {
            $refusal = $context->authorize('update', $existing);

            if ($refusal !== null) {
                throw new AuthorizationException($refusal);
            }

            return $recorder->update($context->set, $existing, fn (): Model => $update($existing));
        }

        $snapshot = $recorder->snapshot($original);

        return DB::transaction(function () use ($context, $recorder, $original, $snapshot, $duplicate, $update): Model {
            $copy = $recorder->create($context->set, fn (): Model => $update($duplicate($original)));

            $entry = $context->set->entries()
                ->where('subject_type', $copy->getMorphClass())
                ->where('subject_id', $copy->getKey())
                ->orderByDesc('position')
                ->first();

            $entry?->forceFill([
                'after' => [
                    ...($entry->after ?? []),
                    '_working_copy_of' => $original->getKey(),
                    '_original' => $snapshot,
                ],
            ])->save();

            return $copy;
        });
    }

    /**
     * The working copy this set already holds for the live record, if any.
     */
    private function existingCopy(ChatToolContext $context, Model $original): ?Model
    {
        $entries = $context->set->entries()
            ->where('subject_type', $original->getMorphClass())
            ->where('operation', ChangeOperation::Create->value)
            ->get();

        foreach ($entries as $entry) {
            if ((int) ($entry->after['_working_copy_of'] ?? 0) !== (int) $original->getKey()) {
                continue;
            }

            // A copy in the trash is gone for the chat: a new one is made.
            $copy = $original->newQuery()->whereKey($entry->subject_id)->first();

            // A copy a human published in the meantime is live content: it is
            // never edited here, a new draft copy is made instead.
            if ($copy !== null && ! $this->hasNonDraftTranslation($copy)) {
                return $copy;
            }
        }

        return null;
    }

    /**
     * Whether any translation of the copy left the draft state.
     */
    private function hasNonDraftTranslation(Model $copy): bool
    {
        if (! method_exists($copy, 'translations')) {
            return false;
        }

        return $copy->translations()
            ->where('status', '!=', PublicationStatus::Draft->value)
            ->exists();
    }
}
