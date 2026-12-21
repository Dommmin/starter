<?php

namespace App\Data\Admin\ArticleCtas;

use App\Models\ArticleCta;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of the box editor. `content` holds every public locale;
 * `updatedAt` is sent back on update (optimistic locking).
 */
#[TypeScript]
class ArticleCtaFormData extends Data
{
    /**
     * @param  array<string, array{title: string, text: string, button_label: string, url: string}>  $content
     * @param  list<int>  $tagIds
     */
    public function __construct(
        public ?int $id,
        public ?string $updatedAt,
        public array $content,
        public array $tagIds,
        public bool $enabled,
        public bool $isDefault,
        public int $sortOrder,
        public ?int $leadMagnetId = null,
    ) {}

    /**
     * @param  list<string>  $locales
     */
    public static function blank(array $locales): self
    {
        return new self(null, null, self::texts(new ArticleCta(['content' => []]), $locales), [], true, false, 0, null);
    }

    /**
     * @param  list<string>  $locales
     */
    public static function fromModel(ArticleCta $cta, array $locales): self
    {
        return new self(
            id: $cta->id,
            updatedAt: $cta->updated_at?->toIso8601String(),
            content: self::texts($cta, $locales),
            tagIds: array_values($cta->tags->modelKeys()),
            enabled: $cta->enabled,
            isDefault: $cta->is_default,
            sortOrder: $cta->sort_order,
            leadMagnetId: $cta->lead_magnet_id,
        );
    }

    /**
     * @param  list<string>  $locales
     * @return array<string, array{title: string, text: string, button_label: string, url: string}>
     */
    private static function texts(ArticleCta $cta, array $locales): array
    {
        $content = [];

        foreach ($locales as $locale) {
            $saved = $cta->content[$locale] ?? null;
            $content[$locale] = [
                'title' => $saved['title'] ?? '',
                'text' => $saved['text'] ?? '',
                'button_label' => $saved['button_label'] ?? '',
                'url' => $saved['url'] ?? '',
            ];
        }

        return $content;
    }
}
