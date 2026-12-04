<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the public `public/projects/show` screen. `bodyHtml` is
 * sanitized server-side; `canonical` is the default-locale URL.
 */
#[TypeScript]
class PublicProjectData extends Data
{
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
        public ?string $solution = null,
        public ?string $outcome = null,
        /** @var list<PublicRelatedLinkData> Published services of the project available in this language. */
        public array $services = [],
        public ?string $contactUrl = null,
    ) {}
}
