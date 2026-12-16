<?php

namespace App\Data\Admin\Services;

use App\Models\Service;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state for creating or editing a service. `updatedAt` must be
 * sent back on update for optimistic locking.
 */
#[TypeScript]
class ServiceFormData extends Data
{
    /**
     * @param  list<ServiceTranslationFormData>  $translations  Extra-language versions, one per language.
     * @param  array<string, mixed>|null  $body  Tiptap JSON document.
     */
    public function __construct(
        public ?int $id,
        public ?string $updatedAt,
        public ?string $name,
        public ?string $description,
        public ?int $coverMediaId,
        public ?string $slug,
        public bool $published,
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
            description: null,
            coverMediaId: null,
            slug: null,
            published: false,
            translations: [],
        );
    }

    public static function fromModel(Service $service): self
    {
        return new self(
            id: $service->id,
            updatedAt: $service->updated_at?->toIso8601String(),
            name: $service->name,
            description: $service->description,
            coverMediaId: $service->cover_media_id,
            slug: $service->slug,
            published: $service->published,
            translations: array_values($service->translations->sortBy('locale')->map(ServiceTranslationFormData::fromModel(...))->all()),
            seoTitle: $service->seo_title,
            seoDescription: $service->seo_description,
            noindex: $service->noindex,
            ogImageMediaId: $service->og_image_media_id,
            body: $service->body,
        );
    }
}
