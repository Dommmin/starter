<?php

namespace App\Data\Admin\Revisions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class RevisionDiffFieldData extends Data
{
    /**
     * @param  string|null  $locale  Null for a setting of the whole record.
     * @param  string  $field  Key under `admin.revisions.diff.fields`.
     * @param  list<RevisionDiffLineData>  $lines  Empty when only the formatting changed.
     */
    public function __construct(
        public ?string $locale,
        public string $field,
        public array $lines,
    ) {}
}
