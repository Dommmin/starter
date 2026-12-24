<?php

namespace App\Data\Admin\Assistant;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Where the proposed theme waits as a draft: the form of a new theme.
 */
#[TypeScript]
class ThemeProposalData extends Data
{
    public function __construct(
        public string $url,
    ) {}
}
