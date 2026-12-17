<?php

namespace App\Http\Resources\Api;

use App\Models\Article;
use App\Models\ArticleTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Article
 */
class ArticleResource extends JsonResource
{
    /**
     * @return array{id: int, edit_url: string, translations: array<string, array{title: string, slug: string, status: string, published_at: string|null}>}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'edit_url' => route('admin.articles.edit', $this->resource),
            'translations' => $this->translations->mapWithKeys(fn (ArticleTranslation $translation): array => [
                $translation->locale => [
                    'title' => $translation->title,
                    'slug' => $translation->slug,
                    'status' => $translation->status->value,
                    'published_at' => $translation->published_at?->toIso8601String(),
                ],
            ])->all(),
        ];
    }
}
