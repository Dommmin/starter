<?php

namespace App\Http\Resources\Api;

use App\Models\Article;
use App\Models\ArticleSeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ArticleSeries
 */
class ArticleSeriesResource extends JsonResource
{
    /**
     * @return array{name: array<string, string>, taken_parts: list<int>}
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'taken_parts' => array_values($this->articles->map(fn (Article $article): int => (int) $article->series_part)->sort()->all()),
        ];
    }
}
