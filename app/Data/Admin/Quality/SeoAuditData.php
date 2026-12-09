<?php

namespace App\Data\Admin\Quality;

use App\Enums\SeoAuditStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class SeoAuditData extends Data
{
    /**
     * @param  string  $checkedAt  When the run was queued or finished.
     * @param  int  $total  All found issues, also those over the limit.
     * @param  list<SeoAuditIssueData>  $issues  Errors first.
     */
    public function __construct(
        public SeoAuditStatus $status,
        public string $checkedAt,
        public int $pages,
        public int $total,
        public array $issues,
    ) {}
}
