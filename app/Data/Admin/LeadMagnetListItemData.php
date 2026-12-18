<?php

namespace App\Data\Admin;

use App\Models\LeadMagnet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Row of the material list with its counters. Requires the `withCount`
 * columns of the index query.
 */
#[TypeScript]
class LeadMagnetListItemData extends Data
{
    public function __construct(
        public int $id,
        public string $title,
        public string $slug,
        public bool $enabled,
        public int $requests,
        public int $confirmed,
        public int $downloads,
    ) {}

    public static function fromModel(LeadMagnet $magnet, string $locale): self
    {
        return new self(
            id: $magnet->id,
            title: $magnet->titleIn($locale),
            slug: $magnet->slug,
            enabled: $magnet->enabled,
            requests: (int) $magnet->getAttribute('requests_count'),
            confirmed: (int) $magnet->getAttribute('confirmed_count'),
            downloads: (int) $magnet->getAttribute('downloads_count'),
        );
    }
}
