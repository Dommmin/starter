<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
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
        public ?MediaImageData $cover,
        public string $coverAlt,
    ) {}

    /**
     * Card of a catalog record: the service itself (default language) or one of its translations.
     */
    public static function fromRecord(Service|ServiceTranslation $record, string $url): self
    {
        return $record instanceof Service ? self::fromModel($record, $url) : self::fromTranslation($record, $url);
    }

    public static function fromModel(Service $service, string $url): self
    {
        return new self(
            title: $service->name,
            summary: $service->description,
            url: $url,
            updatedAt: $service->updated_at?->toIso8601String(),
            cover: $service->cover === null ? null : MediaImageData::fromAsset($service->cover),
            coverAlt: $service->cover->alt ?? '',
        );
    }

    public static function fromTranslation(ServiceTranslation $translation, string $url): self
    {
        return new self(
            title: $translation->name,
            summary: $translation->description,
            url: $url,
            updatedAt: $translation->updated_at?->toIso8601String(),
            cover: $translation->service->cover === null ? null : MediaImageData::fromAsset($translation->service->cover),
            coverAlt: $translation->service->cover->alt ?? '',
        );
    }
}
