<?php

namespace App\Data\Admin\Projects;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Effective list state echoed back to the project list (defaults applied).
 */
#[TypeScript]
class ProjectListFiltersData extends Data
{
    public function __construct(
        public string $search,
        #[LiteralTypeScriptType("'created_at'")]
        public string $sort,
        #[LiteralTypeScriptType("'asc' | 'desc'")]
        public string $direction,
    ) {}
}
