<?php

namespace App\Data\Admin\Services;

use App\Models\Service;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the admin service list.
 */
#[TypeScript]
class ServiceListItemData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public bool $published,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {}

    public static function fromModel(Service $service): self
    {
        return new self(
            id: $service->id,
            name: $service->name,
            slug: $service->slug,
            published: $service->published,
            createdAt: $service->created_at?->toIso8601String(),
            updatedAt: $service->updated_at?->toIso8601String(),
        );
    }
}
