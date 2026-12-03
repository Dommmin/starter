<?php

namespace App\Data\Content;

use App\Data\Media\MediaImageData;
use App\Models\Project;
use App\Models\ProjectTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One card of the public projects list.
 */
#[TypeScript]
class PublicProjectSummaryData extends Data
{
    public function __construct(
        public string $title,
        public ?string $summary,
        public string $url,
        public ?string $updatedAt,
        public ?MediaImageData $cover,
        public string $coverAlt,
    ) {}

    public static function fromModel(Project $project, string $url): self
    {
        return new self(
            title: $project->name,
            summary: $project->problem,
            url: $url,
            updatedAt: $project->updated_at?->toIso8601String(),
            cover: $project->cover === null ? null : MediaImageData::fromAsset($project->cover),
            coverAlt: $project->cover->alt ?? '',
        );
    }

    public static function fromTranslation(ProjectTranslation $translation, string $url): self
    {
        return new self(
            title: $translation->name,
            summary: $translation->problem,
            url: $url,
            updatedAt: $translation->updated_at?->toIso8601String(),
            cover: $translation->project->cover === null ? null : MediaImageData::fromAsset($translation->project->cover),
            coverAlt: $translation->project->cover->alt ?? '',
        );
    }
}
