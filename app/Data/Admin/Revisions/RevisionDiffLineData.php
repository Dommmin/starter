<?php

namespace App\Data\Admin\Revisions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class RevisionDiffLineData extends Data
{
    public function __construct(
        #[LiteralTypeScriptType("'same' | 'removed' | 'added' | 'skipped'")]
        public string $type,
        public string $text,
    ) {}
}
