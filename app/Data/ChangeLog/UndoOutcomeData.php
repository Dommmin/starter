<?php

namespace App\Data\ChangeLog;

use Spatie\LaravelData\Data;

/**
 * What an undo of one entry or of a whole set did.
 */
class UndoOutcomeData extends Data
{
    /**
     * @param  list<int>  $undone  Ids of the entries brought back, in the order they were undone.
     * @param  list<array{entryId: int, fields: list<string>}>  $conflicts  Entries whose record changed after the step; nothing was changed for them.
     * @param  list<array{entryId: int, reason: string}>  $refused  Entries that could not be undone, with the reason.
     * @param  int|null  $undoSetId  The set that stores the undo; null when nothing was undone.
     */
    public function __construct(
        public array $undone,
        public array $conflicts,
        public array $refused,
        public ?int $undoSetId,
    ) {}
}
