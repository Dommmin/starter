<?php

namespace App\Data\Admin\Services;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * UI hints only; every operation is authorized again on the backend.
 */
#[TypeScript]
class ServiceAbilitiesData extends Data
{
    public function __construct(
        public bool $create,
        public bool $update,
        public bool $delete,
    ) {}
}
