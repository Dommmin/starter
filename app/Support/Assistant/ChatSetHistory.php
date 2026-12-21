<?php

namespace App\Support\Assistant;

use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\SiteSetting;
use Illuminate\Database\Eloquent\Collection;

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
        $sets = self::earlier($current);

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
     * One certain sentence per earlier set that was published, built from the
     * entries the set really applied (and nobody undid since), so the agent
     * never claims more is live than is. A set whose applied entries were all
     * undone, or that applied none, gets no sentence.
     *
     * @return list<string>
     */
    public static function publishedNotices(ChangeSet $current): array
    {
        $notices = self::earlier($current)
            ->filter(fn (ChangeSet $set): bool => $set->status === ChangeSetStatus::Published && $set->undone_at === null)
            ->map(fn (ChangeSet $set): ?string => self::publishedNotice($set))
            ->filter()
            ->all();

        return array_values($notices);
    }

    private static function publishedNotice(ChangeSet $set): ?string
    {
        // Pruned steps are gone from the history: they say nothing.
        $entries = $set->entries->whereNull('pruned_at');

        // A set without steps has nothing that could contradict the notice.
        if ($entries->isEmpty()) {
            return self::liveNotice($set);
        }

        $settingsType = (new SiteSetting)->getMorphClass();
        $applied = $entries->filter(fn (ChangeEntry $entry): bool => ($entry->after['_published_by_set'] ?? false) === true);
        $live = $applied->whereNull('undone_at');
        $undone = $applied->count() - $live->count();
        // Steps that were meant to go live (a new record, a settings
        // proposal) but the publish rejected: still waiting, not live.
        $rejected = $entries
            ->whereNull('undone_at')
            ->reject(fn (ChangeEntry $entry): bool => ($entry->after['_published_by_set'] ?? false) === true)
            ->filter(fn (ChangeEntry $entry): bool => $entry->operation === ChangeOperation::Create || $entry->subject_type === $settingsType)
            ->count();

        if ($live->isEmpty()) {
            return null;
        }

        if ($undone === 0 && $rejected === 0) {
            return self::liveNotice($set);
        }

        return "Set #{$set->id} was published by the person, but only part of it is in effect: {$live->count()} of its published steps are live, {$undone} were undone later and {$rejected} were rejected at publishing and stayed drafts or unapplied. Check each record with list_content before you say it is live.";
    }

    private static function liveNotice(ChangeSet $set): string
    {
        return "Set #{$set->id} was published by the person: what it created is live on the site now; records that existed before it, and home sections the person did not tick, keep their previous state.";
    }

    /**
     * @return Collection<int, ChangeSet>
     */
    private static function earlier(ChangeSet $current): Collection
    {
        if ($current->conversation_id === null) {
            return new Collection;
        }

        return ChangeSet::query()
            ->where('conversation_id', $current->conversation_id)
            ->where('user_id', $current->user_id)
            ->whereKeyNot($current->getKey())
            ->with('entries')
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->reverse()
            ->values();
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
