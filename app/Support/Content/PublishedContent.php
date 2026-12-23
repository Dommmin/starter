<?php

namespace App\Support\Content;

use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\PageTranslation;

/**
 * The one answer to "is this content published?" for the rules that ask for
 * the `publish` right. Published means the status of a translation, so an
 * article scheduled for later counts as well: whatever is written there goes
 * public without anyone reading it again.
 */
final class PublishedContent
{
    /**
     * Whether a translation of the record is published: any, or the one in
     * `$locale`. A record in the trash answers for the state it would come
     * back with.
     */
    public static function has(Page|Article $record, ?string $locale = null): bool
    {
        return $record->translations()
            ->withoutGlobalScope($record instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE)
            ->where('status', PublicationStatus::Published->value)
            ->when($locale !== null, fn ($query) => $query->where('locale', $locale))
            ->exists();
    }

    /**
     * Whether a page that uses the block is published in the language of the
     * block. Pages in the trash count: a change of the block is written to
     * their sections too, and they come back published.
     */
    public static function usesBlock(ContentBlock $block): bool
    {
        return PageTranslation::query()
            ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
            ->where('status', PublicationStatus::Published->value)
            ->where('locale', $block->locale)
            ->whereIn('page_id', $block->sections()->select('page_id'))
            ->exists();
    }
}
