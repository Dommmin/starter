<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `public/services/show` screen. `bodyHtml` is
 * sanitized server-side; `canonical` is the default-locale URL.
 */
#[TypeScript]
class PublicServiceData extends Data
{
    /**
     * @param  list<PublicRelatedLinkData>  $projects  Published projects of the service in the page language.
     */
    public function __construct(
        public string $title,
        public ?string $summary,
        public ?string $bodyHtml,
        public string $canonical,
        public string $listUrl,
        public string $locale,
        public ?string $updatedAt,
        public ?MediaImageData $cover,
        public string $coverAlt,
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public bool $noindex = false,
        public ?string $ogImage = null,
        public ?string $contactUrl = null,
        public array $projects = [],
        public bool $endsWithAction = false,
    ) {}
}
