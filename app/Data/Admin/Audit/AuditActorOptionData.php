<?php

namespace App\Data\Admin\Audit;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One option of the audit list's actor filter.
 */
#[TypeScript]
class AuditActorOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
    ) {}
}
