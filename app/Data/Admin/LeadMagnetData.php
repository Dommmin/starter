<?php

namespace App\Data\Admin;

use App\Models\LeadMagnet;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Form state of the material editor. `content` holds every public locale;
 * `updatedAt` is sent back on update (optimistic locking).
 */
#[TypeScript]
class LeadMagnetData extends Data
{
    /**
     * @param  array<string, array{title: string, description: string, cta_label: string}>  $content
     */
    public function __construct(
        public ?int $id,
        public ?string $updatedAt,
        public string $slug,
        public array $content,
        public ?int $mediaAssetId,
        public ?int $coverMediaId,
        public bool $enabled,
    ) {}

    /**
     * @param  list<string>  $locales
     */
    public static function blank(array $locales): self
    {
        return new self(null, null, '', self::texts(new LeadMagnet(['content' => []]), $locales), null, null, true);
    }

    /**
     * @param  list<string>  $locales
     */
    public static function fromModel(LeadMagnet $magnet, array $locales): self
    {
        return new self(
            id: $magnet->id,
            updatedAt: $magnet->updated_at?->toIso8601String(),
            slug: $magnet->slug,
            content: self::texts($magnet, $locales),
            mediaAssetId: $magnet->media_asset_id,
            coverMediaId: $magnet->cover_media_id,
            enabled: $magnet->enabled,
        );
    }

    /**
     * @param  list<string>  $locales
     * @return array<string, array{title: string, description: string, cta_label: string}>
     */
    private static function texts(LeadMagnet $magnet, array $locales): array
    {
        $content = [];

        foreach ($locales as $locale) {
            $saved = $magnet->content[$locale] ?? null;
            $content[$locale] = [
                'title' => $saved['title'] ?? '',
                'description' => $saved['description'] ?? '',
                'cta_label' => $saved['cta_label'] ?? '',
            ];
        }

        return $content;
    }
}
