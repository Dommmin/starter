<?php

namespace App\Ai\Tools\Chat\Concerns;

use App\Ai\Tools\Chat\ChatToolContext;
use App\Services\ChangeLog\ChangeRecorder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The working copy of a published page or article: a draft duplicate that
 * the tool changes instead of the live record. The entry of the set
 * remembers which record the copy was made from and what that record held.
 */
trait SavesWorkingCopy
{
    /**
     * @template TModel of Model
     *
     * @param  TModel  $original
     * @param  Closure(TModel): TModel  $duplicate  Makes the draft copy of the live record.
     * @param  Closure(TModel): TModel  $update  Changes the copy.
     */
    protected function createWorkingCopy(ChatToolContext $context, Model $original, Closure $duplicate, Closure $update): Model
    {
        $recorder = app(ChangeRecorder::class);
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
}
