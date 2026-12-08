<?php

namespace App\Models;

use App\Casts\JsonArray;
use Carbon\CarbonImmutable;
use Database\Factories\ArticleSeriesFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ordered group of articles, e.g. a course in parts. The name is translated;
 * the part number lives on the article and is shared by its translations.
 *
 * @property int $id
 * @property array<string, string> $name Keyed by locale.
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Article> $articles
 */
#[Table('article_series')]
#[Fillable(['name'])]
class ArticleSeries extends Model
{
    /** @use HasFactory<ArticleSeriesFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => JsonArray::class,
        ];
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'series_id');
    }

    /**
     * Name in the locale, then the fallback locale, then any name.
     */
    public function nameIn(string $locale, string $fallback): string
    {
        return $this->name[$locale] ?? $this->name[$fallback] ?? (string) (array_values($this->name)[0] ?? '');
    }
}
