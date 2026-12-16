<?php

namespace App\Data\Home;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Stored content of the `services` section. The services come from the
 * published catalog in its manual order; `limit` null shows all of them.
 */
#[TypeScript]
class ServicesContentData extends Data
{
    public const int MAX_LIMIT = 12;

    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?int $limit = null,
    ) {}
}
