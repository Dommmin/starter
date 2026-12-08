<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Language-independent identity of an article: its cover image, tags and
 * authors.
 * Everything visible to visitors (title, slug, excerpt, body, SEO,
 * publication) lives in ArticleTranslation.
 *
 * @property int $id
 * @property int|null $cover_media_id
 * @property int|null $series_id
 * @property int|null $series_part
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property bool $comments_enabled
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at In the trash since.
 * @property-read Collection<int, ArticleTranslation> $translations
 * @property-read MediaAsset|null $cover
 * @property-read Collection<int, Tag> $tags
 */
#[Fillable(['cover_media_id', 'created_by', 'updated_by', 'comments_enabled', 'series_id', 'series_part'])]
class Article extends Model
{
    /** @use HasFactory<ArticleFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['comments_enabled' => true];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['comments_enabled' => 'boolean'];
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return HasMany<ArticleTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(ArticleTranslation::class);
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    /**
     * Tags shared by every translation of the article.
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('slug');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the translation for the given locale from the eager loaded
     * `translations` relation (strict mode forbids lazy loading here).
     */
    public function translation(string $locale): ?ArticleTranslation
    {
        return $this->translations->firstWhere('locale', $locale);
    }

    /**
     * @return BelongsTo<ArticleSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(ArticleSeries::class, 'series_id');
    }
}
