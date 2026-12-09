<?php

namespace App\Data\Admin\Quality;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class SeoAuditIssueData extends Data
{
    /**
     * @param  string  $severity  `error` or `warning`.
     * @param  string  $check  Key of the failed check, translated by the panel.
     * @param  string  $detail  Technical detail from the crawler, in English.
     */
    public function __construct(
        public string $severity,
        public string $check,
        public string $url,
        public string $detail,
    ) {}
}
