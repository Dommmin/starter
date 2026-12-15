<?php

namespace App\Data\Admin\Projects;

use App\Models\ProjectTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of one extra-language version of a project.
 */
#[TypeScript]
class ProjectTranslationFormData extends Data
{
    /**
     * @param  array<string, mixed>|null  $body  Tiptap JSON document.
     */
    public function __construct(
        public string $locale,
        public string $name,
        public ?string $problem,
        public ?string $solution,
        public ?string $outcome,
        public string $slug,
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public bool $noindex = false,
        public ?array $body = null,
    ) {}

    public static function fromModel(ProjectTranslation $translation): self
    {
        return new self(
            locale: $translation->locale,
            name: $translation->name,
            problem: $translation->problem,
            solution: $translation->solution,
            outcome: $translation->outcome,
            slug: $translation->slug,
            seoTitle: $translation->seo_title,
            seoDescription: $translation->seo_description,
            noindex: $translation->noindex,
            body: $translation->body,
        );
    }
}
