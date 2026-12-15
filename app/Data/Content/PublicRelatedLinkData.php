<?php

namespace App\Data\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A labelled link to a related public record (e.g. a service of a project).
 */
#[TypeScript]
class PublicRelatedLinkData extends Data
{
    public function __construct(
        public string $title,
        public string $url,
    ) {}
}
