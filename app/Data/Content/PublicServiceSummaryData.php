<?php

namespace App\Data\Content;

use App\Models\Service;
use App\Models\ServiceTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One card of the public services list.
 */
#[TypeScript]
class PublicServiceSummaryData extends Data
{
    public function __construct(
        public string $title,
        public ?string $summary,
        public string $url,
        public ?string $updatedAt,
    ) {}

    public static function fromModel(Service $service, string $url): self
    {
        return new self(
            title: $service->name,
            summary: $service->description,
            url: $url,
            updatedAt: $service->updated_at?->toIso8601String(),
        );
    }

    public static function fromTranslation(ServiceTranslation $translation, string $url): self
    {
        return new self(
            title: $translation->name,
            summary: $translation->description,
            url: $url,
            updatedAt: $translation->updated_at?->toIso8601String(),
        );
    }
}
