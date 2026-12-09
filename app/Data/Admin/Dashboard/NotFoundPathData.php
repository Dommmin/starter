<?php

namespace App\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A public path that answered 404, with how often.
 */
#[TypeScript]
class NotFoundPathData extends Data
{
    public function __construct(
        public string $path,
        public int $hits,
    ) {}
}
