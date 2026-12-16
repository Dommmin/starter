<?php

namespace App\Data\Admin\Services;

use App\Models\ServiceTranslation;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of one extra-language version of a service.
 */
#[TypeScript]
class ServiceTranslationFormData extends Data
{
    /**
     * @param  array<string, mixed>|null  $body  Tiptap JSON document.
     */
    public function __construct(
        public string $locale,
        public string $name,
        public string $description,
        public string $slug,
        public ?string $seoTitle = null,
        public ?string $seoDescription = null,
        public bool $noindex = false,
        public ?array $body = null,
    ) {}

    public static function fromModel(ServiceTranslation $translation): self
    {
        return new self(
            locale: $translation->locale,
            name: $translation->name,
            description: $translation->description,
            slug: $translation->slug,
            seoTitle: $translation->seo_title,
            seoDescription: $translation->seo_description,
            noindex: $translation->noindex,
            body: $translation->body,
        );
    }
}
