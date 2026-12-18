<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public page of one material.
 */
#[TypeScript]
class LeadMagnetPageData extends Data
{
    /**
     * @param  array<string, string>  $alternates  Addresses of the languages the material exists in.
     */
    public function __construct(
        public LeadMagnetOfferData $offer,
        public string $canonical,
        public string $locale,
        public array $alternates,
        public ?MediaImageData $cover,
        public string $coverAlt,
        public ?string $ogImage,
    ) {}
}
