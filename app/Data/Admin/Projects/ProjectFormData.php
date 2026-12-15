<?php

namespace App\Data\Admin\Projects;

use App\Models\Project;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state for creating or editing a project. `updatedAt` must be
 * sent back on update for optimistic locking.
 */
#[TypeScript]
class ProjectFormData extends Data
{
    /**
     * @param  list<int>  $serviceIds  Ids of the linked services.
     * @param  list<ProjectTranslationFormData>  $translations  Extra-language versions, one per language.
     * @param  array<string, mixed>|null  $body  Tiptap JSON document.
     */
    public function __construct(
        public ?int $id,
        public ?string $updatedAt,
        public ?string $name,
        public ?string $problem,
        public ?string $solution,
        public ?string $outcome,
        public ?int $coverMediaId,
        public ?string $slug,
        public bool $published,
        public array $serviceIds,
        public array $translations,
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public bool $noindex = false,
        public ?int $ogImageMediaId = null,
        public ?array $body = null,
    ) {}

    public static function blank(): self
    {
        return new self(
            id: null,
            updatedAt: null,
            name: null,
            problem: null,
            solution: null,
            outcome: null,
            coverMediaId: null,
            slug: null,
            published: false,
            serviceIds: [],
            translations: [],
        );
    }

    public static function fromModel(Project $project): self
    {
        return new self(
            id: $project->id,
            updatedAt: $project->updated_at?->toIso8601String(),
            name: $project->name,
            problem: $project->problem,
            solution: $project->solution,
            outcome: $project->outcome,
            coverMediaId: $project->cover_media_id,
            slug: $project->slug,
            published: $project->published,
            serviceIds: array_values(array_map(intval(...), $project->services()->orderBy('services.id')->pluck('services.id')->all())),
            translations: array_values($project->translations->sortBy('locale')->map(ProjectTranslationFormData::fromModel(...))->all()),
            seoTitle: $project->seo_title,
            seoDescription: $project->seo_description,
            noindex: $project->noindex,
            ogImageMediaId: $project->og_image_media_id,
            body: $project->body,
        );
    }
}
