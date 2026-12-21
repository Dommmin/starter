<?php

namespace App\Support\Assistant;

use App\Enums\ChangeSetStatus;
use App\Models\ChangeSet;

/**
 * Tells the chat agent what the earlier change sets of the same conversation
 * ended up as, so it does not assume that its earlier drafts went live.
 */
final class ChatSetHistory
{
    private const LIMIT = 5;

    /**
     * One line per earlier set of this conversation and author (latest five,
     * oldest first); null when there is none.
     */
    public static function summary(ChangeSet $current): ?string
    {
        if ($current->conversation_id === null) {
            return null;
        }

        $sets = ChangeSet::query()
            ->where('conversation_id', $current->conversation_id)
            ->where('user_id', $current->user_id)
            ->whereKeyNot($current->getKey())
            ->with('entries')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->reverse();

        if ($sets->isEmpty()) {
            return null;
        }

        return $sets->map(function (ChangeSet $set): string {
            $status = $set->undone_at !== null && $set->status === ChangeSetStatus::Published
                ? 'undone'
                : $set->status->value;

            $counts = $set->entries
                ->groupBy(fn ($entry) => $entry->operation->value)
                ->map(fn ($entries, string $operation) => $entries->count().' '.$operation)
                ->values()
                ->implode(', ');

            return "#{$set->id}: {$status}, ".($counts !== '' ? $counts : 'no entries');
        })->implode("\n");
    }
}
