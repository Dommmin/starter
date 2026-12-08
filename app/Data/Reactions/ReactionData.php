<?php

namespace App\Data\Reactions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Votes on one article or comment: totals and the visitor's own vote only.
 * `url` is set when the visitor may vote, `signInUrl` when signing in or
 * confirming the address would allow it.
 */
#[TypeScript]
class ReactionData extends Data
{
    public function __construct(
        public int $likes,
        public int $dislikes,
        #[LiteralTypeScriptType('-1 | 0 | 1')]
        public int $mine,
        public ?string $url,
        public ?string $signInUrl,
    ) {}
}
