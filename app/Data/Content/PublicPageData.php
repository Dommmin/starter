<?php

namespace App\Data\Content;

use App\Data\Contact\ContactFormData;
use App\Data\Home\HomeSectionData;
use App\Data\Media\MediaImageData;
use App\Models\PageTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `pages/show` screen. A Tiptap body arrives as
 * `bodyHtml`, produced by RichTextRenderer from the closed schema and safe to
 * inject; a markdown body arrives as `bodyMarkdown` with the DAM images it
 * references in `bodyMedia`. `preview` is set only by the signed admin
 * preview.
 */
#[TypeScript]
class PublicPageData extends Data
{
    /**
     * @param  array<int|string, MediaImageData>  $bodyMedia  Images of the markdown body, keyed by asset id (JSON turns a numeric key into a string).
     * @param  array<string, string>  $alternates  Locale (and `x-default`) => canonical URL of each published translation.
     * @param  list<HomeSectionData>|null  $sections
     */
    public function __construct(
        public string $title,
        public ?string $metaDescription,
        public ?string $bodyHtml,
        public ?string $bodyMarkdown,
        public array $bodyMedia,
        public string $locale,
        public ?string $publishedAt,
        public array $alternates,
        public ?ContentPreviewData $preview = null,
        public string $layoutMode = 'rich_text',
        public ?array $sections = null,
        public ?ContactFormData $contactForm = null,
        public ?string $seoTitle = null,
        public bool $noindex = false,
        public ?string $ogImage = null,
    ) {}

    /**
     * @param  array<int|string, MediaImageData>  $bodyMedia
     * @param  string|null  $bodySummary  First paragraph of the body in its own format, used when the translation has no meta description.
     * @param  array<string, string>  $alternates
     * @param  list<HomeSectionData>|null  $sections
     */
    public static function fromTranslation(
        PageTranslation $translation,
        ?string $bodyHtml,
        ?string $bodyMarkdown,
        array $bodyMedia,
        ?string $bodySummary,
        array $alternates,
        ?ContentPreviewData $preview = null,
        string $layoutMode = 'rich_text',
        ?array $sections = null,
        ?ContactFormData $contactForm = null,
    ): self {
        return new self(
            title: $translation->title,
            metaDescription: $translation->meta_description ?? $bodySummary,
            bodyHtml: $bodyHtml,
            bodyMarkdown: $bodyMarkdown,
            bodyMedia: $bodyMedia,
            locale: $translation->locale,
            publishedAt: $translation->published_at?->toIso8601String(),
            alternates: $alternates,
            preview: $preview,
            layoutMode: $layoutMode,
            sections: $sections,
            contactForm: $contactForm,
            seoTitle: $translation->seo_title,
            noindex: $translation->noindex,
            ogImage: $translation->loadMissing('ogImage')->ogImage === null ? null : url(MediaImageData::fromAsset($translation->ogImage)->src),
        );
    }
}
