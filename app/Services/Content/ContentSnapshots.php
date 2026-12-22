<?php

namespace App\Services\Content;

use App\Contracts\Content\Snapshotable;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\Page;
use App\Models\PageSection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the history of the content of pages, articles and every other
 * record that is {@see Snapshotable}. Callers record a snapshot inside their
 * transaction, before they change anything.
 */
class ContentSnapshots
{
    /** Newest revisions kept for each record. */
    public const int KEEP = 20;

    /**
     * Store the given content, unless it equals the newest stored one; the
     * content of the record itself when none is given.
     *
     * @param  array<string, mixed>|null  $snapshot  Content captured before the change, when the record already holds the new one.
     */
    public function record(Page|Article|(Snapshotable&Model) $record, ?int $authorId, ?array $snapshot = null): void
    {
        $snapshot ??= $this->capture($record);
        $latest = $this->query($record)->orderByDesc('id')->first();

        if ($latest !== null && $latest->snapshot == $snapshot) {
            return;
        }

        ContentRevision::query()->create([
            'subject_type' => $record->getMorphClass(),
            'subject_id' => $record->getKey(),
            'author_id' => $authorId,
            'snapshot' => $snapshot,
        ]);

        $oldestKept = $this->query($record)->orderByDesc('id')->skip(self::KEEP - 1)->value('id');

        if (is_numeric($oldestKept)) {
            $this->query($record)->where('id', '<', (int) $oldestKept)->delete();
        }
    }

    /**
     * Remove the history of a record that is deleted for good.
     */
    public function forget(Page|Article|(Snapshotable&Model) $record): void
    {
        $this->query($record)->delete();
    }

    /**
     * @return Builder<ContentRevision>
     */
    public function query(Page|Article|(Snapshotable&Model) $record): Builder
    {
        return ContentRevision::query()
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey());
    }

    /**
     * @return array<string, mixed>
     */
    public function capture(Page|Article|(Snapshotable&Model) $record): array
    {
        if ($record instanceof Snapshotable) {
            return $record->toContentSnapshot();
        }

        $translations = [];
        foreach ($record->translations()->orderBy('locale')->get() as $translation) {
            $translations[$translation->locale] = [
                'title' => $translation->title,
                'meta_description' => $translation->meta_description,
                'body' => $translation->body,
                'body_markdown' => $translation->body_markdown,
                ...($record instanceof Article ? ['excerpt' => $translation->getAttribute('excerpt')] : []),
            ];
        }

        if ($record instanceof Article) {
            return ['translations' => $translations];
        }

        return [
            'translations' => $translations,
            'layout_mode' => (string) Page::query()->whereKey($record->id)->value('layout_mode'),
            'sections' => $record->sections()->orderBy('locale')->orderBy('position')->orderBy('id')->get()
                ->map(static fn (PageSection $section): array => [
                    'content_block_id' => $section->content_block_id,
                    'locale' => $section->locale,
                    'type' => $section->type->value,
                    'position' => $section->position,
                    'enabled' => $section->enabled,
                    'content' => $section->content->toArray(),
                ])
                ->values()
                ->all(),
        ];
    }
}
