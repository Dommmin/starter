<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use App\Models\ArticleTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One card of the public article list.
 */
#[TypeScript]
class ArticleSummaryData extends Data
{
    /**
     * @param  list<PublicTagData>  $tags
     */
    public function __construct(
        public string $title,
        public string $url,
        public ?string $excerpt,
        public ?string $publishedAt,
        public ?MediaImageData $cover,
        public string $coverAlt,
        public array $tags = [],
        public ?int $readingMinutes = null,
    ) {}

    /**
     * Requires `article.cover` to be eager loaded.
     *
     * @param  list<PublicTagData>  $tags
     * @param  MediaImageData|null  $drawn  Shown when the article has no cover of its own.
     */
    public static function fromTranslation(ArticleTranslation $translation, string $url, array $tags = [], ?int $readingMinutes = null, ?MediaImageData $drawn = null): self
    {
        $cover = $translation->article->cover;

        return new self(
            title: $translation->title,
            url: $url,
            excerpt: $translation->excerpt,
            publishedAt: $translation->published_at?->toIso8601String(),
            cover: $cover === null ? $drawn : MediaImageData::fromAsset($cover),
            coverAlt: $cover->alt ?? '',
            tags: $tags,
            readingMinutes: $readingMinutes,
        );
    }
}
