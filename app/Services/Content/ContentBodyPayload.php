<?php

namespace App\Services\Content;

use App\Data\Media\MediaImageData;
use App\Enums\ContentFormat;
use App\Models\ArticleTranslation;
use App\Models\PageTranslation;
use App\Repositories\Media\MediaAssetRepository;

/**
 * The body of a translation as the public screens need it: server-rendered
 * HTML for a Tiptap document, or the markdown with the DAM images it
 * references. One place decides the contract, so the public controllers and
 * the admin preview cannot drift apart.
 */
class ContentBodyPayload
{
    public function __construct(
        private readonly RichTextRenderer $richText,
        private readonly MarkdownText $markdown,
        private readonly MediaAssetRepository $media,
    ) {}

    /**
     * @return array{bodyHtml: string|null, bodyMarkdown: string|null, bodyMedia: array<int|string, MediaImageData>, summary: string|null}
     */
    public function forTranslation(PageTranslation|ArticleTranslation $translation): array
    {
        if ($translation->contentFormat() === ContentFormat::Tiptap) {
            return [
                'bodyHtml' => $this->richText->toHtml($translation->body),
                'bodyMarkdown' => null,
                'bodyMedia' => [],
                'summary' => RichTextRenderer::summary($translation->body),
            ];
        }

        $markdown = (string) $translation->body_markdown;

        return [
            'bodyHtml' => null,
            'bodyMarkdown' => $markdown,
            'bodyMedia' => $this->images($markdown),
            'summary' => $this->markdown->summary($markdown),
        ];
    }

    /**
     * Current variants of the clean images the markdown references. An asset
     * that is gone or no longer usable is left out, so the renderer skips the
     * image instead of printing an empty tag.
     *
     * Keys are asset ids; PHP keeps a numeric id as an integer key, and JSON
     * turns it back into the string key the screen looks up.
     *
     * @return array<int|string, MediaImageData>
     */
    private function images(string $markdown): array
    {
        $images = [];

        foreach ($this->media->usableImagesByIds($this->markdown->mediaIds($markdown)) as $id => $asset) {
            $image = MediaImageData::fromAsset($asset);

            if ($image !== null) {
                $images[(string) $id] = $image;
            }
        }

        return $images;
    }
}
