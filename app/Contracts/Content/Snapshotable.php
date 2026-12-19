<?php

namespace App\Contracts\Content;

/**
 * A record whose content is versioned in `content_revisions`.
 */
interface Snapshotable
{
    /**
     * Content fields of the record as one revision snapshot: the editable
     * fields without the key, the timestamps, the publication state and the
     * position.
     *
     * @return array<string, mixed>
     */
    public function toContentSnapshot(): array;

    /**
     * Put the content of a snapshot back on the record; the caller saves it.
     * The publication state, `position`, a menu `parent_id` and
     * `updated_at` stay as they are.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function applyContentSnapshot(array $snapshot): void;
}
