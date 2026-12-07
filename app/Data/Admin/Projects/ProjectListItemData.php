<?php

namespace App\Data\Admin\Projects;

use App\Models\Project;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the admin project list.
 */
#[TypeScript]
class ProjectListItemData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public string $slug,
        public bool $published,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {}

    public static function fromModel(Project $project): self
    {
        return new self(
            id: $project->id,
            name: $project->name,
            slug: $project->slug,
            published: $project->published,
            createdAt: $project->created_at?->toIso8601String(),
            updatedAt: $project->updated_at?->toIso8601String(),
        );
    }
}
