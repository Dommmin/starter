<?php

namespace App\Data\Home;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Stored content of the `switcher` section (at most MAX_ITEMS views).
 */
#[TypeScript]
class SwitcherContentData extends Data
{
    public const int MAX_ITEMS = 6;

    /**
     * @param  list<SwitcherItemData>  $items
     */
    public function __construct(
        #[DataCollectionOf(SwitcherItemData::class)]
        public array $items = [],
        public ?string $title = null,
        public ?string $description = null,
    ) {}
}
