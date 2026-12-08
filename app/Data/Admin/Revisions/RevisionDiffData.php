<?php

namespace App\Data\Admin\Revisions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class RevisionDiffData extends Data
{
    /**
     * @param  list<RevisionDiffFieldData>  $fields  Changed fields only.
     */
    public function __construct(public array $fields) {}
}
