<?php

namespace App\Data\Admin\System;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One model of the select on the AI page. Prices are USD per million tokens
 * (only OpenRouter gives them; null otherwise); `recommended` is the key of
 * our short note for a model we recommend, null otherwise.
 */
#[TypeScript]
class AiModelData extends Data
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
