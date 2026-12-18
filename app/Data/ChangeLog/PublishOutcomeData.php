<?php

namespace App\Data\ChangeLog;

use Spatie\LaravelData\Data;

/**
 * What publishing one change set did.
 */
class PublishOutcomeData extends Data
{
    /**
     * @param  list<int>  $published  Ids of the entries that became visible.
     * @param  list<array{entryId: int, fields: list<string>}>  $conflicts  Entries whose live record a person changed after the working copy was made; nothing was changed for them.
     * @param  list<array{entryId: int, reason: string}>  $refused  Entries that could not be published, with the reason.
     */
    public function __construct(
        public array $published,
        public array $conflicts,
        public array $refused,
    ) {}
}
