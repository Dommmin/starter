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
    /**
     * @param  list<PublicRelatedLinkData>  $services  Published services of the project in the page language.
     * @param  string|null  $contactUrl  Contact section of the home page; null when the language has none.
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
        public ?string $solution = null,
        public ?string $outcome = null,
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public bool $noindex = false,
        public ?string $ogImage = null,
        public array $services = [],
        public ?string $contactUrl = null,
        public ?PublicProjectSummaryData $previousProject = null,
        public ?PublicProjectSummaryData $nextProject = null,
    ) {}
}
