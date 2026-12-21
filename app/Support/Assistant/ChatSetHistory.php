<?php

namespace App\Support\Assistant;

use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\SiteSetting;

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

            $settingsType = (new SiteSetting)->getMorphClass();
            [$settings, $records] = $set->entries->partition(fn (ChangeEntry $entry): bool => $entry->subject_type === $settingsType);

            $parts = $records
                ->groupBy(fn (ChangeEntry $entry) => $entry->operation->value)
                ->map(fn ($entries, string $operation) => $entries->count().' '.$operation)
                ->values()
                ->all();

            // A settings proposal changes the live site when the set is
            // published, unlike the drafts of records: said apart.
            foreach ([true, false] as $applied) {
                $count = $settings->filter(fn (ChangeEntry $entry): bool => self::applied($set, $entry) === $applied)->count();

                if ($count > 0) {
                    $parts[] = $count.' site settings proposal'.($applied ? ' applied' : ' not applied');
                }
            }

            $counts = implode(', ', $parts);

            return "#{$set->id}: {$status}, ".($counts !== '' ? $counts : 'no entries');
        })->implode("\n");
    }

    /**
     * Whether the proposal of a settings step reached the live settings: the
     * set was published with it and nobody undid it since.
     */
    private static function applied(ChangeSet $set, ChangeEntry $entry): bool
    {
        return $set->status === ChangeSetStatus::Published
            && $set->undone_at === null
            && $entry->undone_at === null
            && ($entry->after['_published_by_set'] ?? false) === true;
    }
}
