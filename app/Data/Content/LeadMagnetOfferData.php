<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use App\Models\LeadMagnet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One material offered for a newsletter sign-up, in the reader's language.
 */
#[TypeScript]
class LeadMagnetOfferData extends Data
{
    public function __construct(
        public string $slug,
        public string $title,
        public string $description,
        public string $ctaLabel,
        public ?string $coverUrl,
    ) {}

    public static function fromModel(LeadMagnet $magnet, string $locale): self
    {
        $content = $magnet->contentIn($locale);
        $cover = $magnet->cover === null ? null : MediaImageData::fromAsset($magnet->cover);

        return new self(
            slug: $magnet->slug,
            title: (string) ($content['title'] ?? ''),
            description: (string) ($content['description'] ?? ''),
            ctaLabel: (string) ($content['cta_label'] ?? ''),
            coverUrl: $cover === null ? null : url($cover->src),
        );
    }
}
