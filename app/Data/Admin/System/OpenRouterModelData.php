<?php

namespace App\Data\Admin\System;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One model of the OpenRouter select on the System page. Prices are USD per
 * million tokens (null when OpenRouter gives no fixed price); `recommended`
 * is the key of our short note for a model we recommend, null otherwise.
 */
#[TypeScript]
class OpenRouterModelData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?float $promptPerMillion,
        public ?float $completionPerMillion,
        public bool $supportsTools,
        public ?string $recommended,
    ) {}
}
