<?php

namespace App\Data\Admin\Content;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class CatalogOrderItemData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
        public bool $published,
    ) {}
}
