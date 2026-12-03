<?php

namespace App\Data\Content;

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
    ) {}

    public static function fromModel(Project $project, string $url): self
    {
        return new self(
            title: $project->name,
            summary: $project->problem,
            url: $url,
            updatedAt: $project->updated_at?->toIso8601String(),
        );
    }

    public static function fromTranslation(ProjectTranslation $translation, string $url): self
    {
        return new self(
            title: $translation->name,
            summary: $translation->problem,
            url: $url,
            updatedAt: $translation->updated_at?->toIso8601String(),
        );
    }
}
