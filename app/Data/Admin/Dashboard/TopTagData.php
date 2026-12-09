<?php

namespace App\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A tag with the number of articles published under it.
 */
#[TypeScript]
class TopTagData extends Data
{
    public function __construct(
        public string $name,
        public int $count,
    ) {}
}
