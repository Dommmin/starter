<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What surrounds the body of a public article. An element that is switched
 * off or has nothing to show is null or empty.
 */
#[TypeScript]
class ArticleExtrasData extends Data
{
    /**
     * @param  list<ArticleLinkData>  $related
     * @param  list<string>  $headings  Titles of the table of contents.
     */
    public function __construct(
        public ?int $readingMinutes = null,
        public ?ArticleSeriesData $series = null,
        public array $related = [],
        public ?ArticleLinkData $previous = null,
        public ?ArticleLinkData $next = null,
        public array $headings = [],
        public ?ArticleCtaData $cta = null,
    ) {}
}
