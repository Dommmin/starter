<?php

namespace App\Data\Content;

use App\Data\Comments\ArticleCommentsData;
use App\Data\Media\MediaImageData;
use App\Data\Reactions\ReactionData;
use App\Models\ArticleTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `articles/show` screen. A Tiptap body arrives as
 * `bodyHtml`, produced by RichTextRenderer from the closed schema and safe to
 * inject; a markdown body arrives as `bodyMarkdown` with the DAM images it
 * references in `bodyMedia`. `preview` is set only by the signed admin
 * preview. `generatedImage` is the sharing image drawn for an article without
 * a cover.
 */
#[TypeScript]
class PublicArticleData extends Data
{
    /**
     * @param  array<int|string, MediaImageData>  $bodyMedia  Images of the markdown body, keyed by asset id (JSON turns a numeric key into a string).
     * @param  array<string, string>  $alternates  Locale (and `x-default`) => canonical URL of each visible translation.
     * @param  list<PublicTagData>  $tags
     */
    public function __construct(
        public string $title,
        public ?string $excerpt,
        public ?string $metaDescription,
        public ?string $bodyHtml,
        public ?string $bodyMarkdown,
        public array $bodyMedia,
        public string $locale,
        public ?string $publishedAt,
        public ?string $updatedAt,
        public ?MediaImageData $cover,
        public string $coverAlt,
        public string $listUrl,
        public array $alternates,
        public ?ContentPreviewData $preview = null,
        public array $tags = [],
        public ?ArticleCommentsData $comments = null,
        public ArticleExtrasData $extras = new ArticleExtrasData,
        public ?ReactionData $reactions = null,
        public ?string $generatedImage = null,
        public ?string $seoTitle = null,
        public bool $noindex = false,
        public ?string $ogImage = null,
    ) {}

    /**
     * Requires the `article.cover` relation to be eager loaded.
     *
     * @param  array<int|string, MediaImageData>  $bodyMedia
     * @param  string|null  $bodySummary  First paragraph of the body in its own format, used when the translation has neither meta description nor excerpt.
     * @param  array<string, string>  $alternates
     * @param  list<PublicTagData>  $tags
     */
    public static function fromTranslation(
        ArticleTranslation $translation,
        ?string $bodyHtml,
        ?string $bodyMarkdown,
        array $bodyMedia,
        ?string $bodySummary,
        string $listUrl,
        array $alternates,
        ?ContentPreviewData $preview = null,
        array $tags = [],
        ?ArticleCommentsData $comments = null,
        ArticleExtrasData $extras = new ArticleExtrasData,
        ?ReactionData $reactions = null,
        ?string $generatedImage = null,
    ): self {
        $cover = $translation->article->cover;

        return new self(
            title: $translation->title,
            excerpt: $translation->excerpt,
            metaDescription: $translation->meta_description ?? $translation->excerpt ?? $bodySummary,
            bodyHtml: $bodyHtml,
            bodyMarkdown: $bodyMarkdown,
            bodyMedia: $bodyMedia,
            locale: $translation->locale,
            publishedAt: $translation->published_at?->toIso8601String(),
            updatedAt: $translation->updated_at?->toIso8601String(),
            cover: $cover === null ? null : MediaImageData::fromAsset($cover),
            coverAlt: $cover->alt ?? '',
            listUrl: $listUrl,
            alternates: $alternates,
            preview: $preview,
            tags: $tags,
            comments: $comments,
            extras: $extras,
            reactions: $reactions,
            generatedImage: $generatedImage,
            seoTitle: $translation->seo_title,
            noindex: $translation->noindex,
            ogImage: $translation->loadMissing('ogImage')->ogImage === null ? null : url(MediaImageData::fromAsset($translation->ogImage)->src),
        );
    }
}
