<?php

namespace App\Data\Admin\ArticleCtas;

use App\Models\ArticleCta;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Row of the call to action list. Requires the `tags` relation.
 */
#[TypeScript]
class ArticleCtaListItemData extends Data
{
    /**
     * @param  list<string>  $tags  Tag names in the panel locale.
     */
    public function __construct(
        public int $id,
        public string $title,
        public array $tags,
        public bool $enabled,
        public bool $isDefault,
        public int $sortOrder,
    ) {}

    public static function fromModel(ArticleCta $cta, string $locale, string $fallback): self
    {
        $tags = [];
        foreach ($cta->tags as $tag) {
            $tags[] = $tag->nameIn($locale, $fallback);
        }

        return new self(
            id: $cta->id,
            title: $cta->titleIn($locale, $fallback),
            tags: $tags,
            enabled: $cta->enabled,
            isDefault: $cta->is_default,
            sortOrder: $cta->sort_order,
        );
    }
}
