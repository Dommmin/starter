<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Enums\ContentFormat;
use App\Enums\PublicationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ArticleTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;

/**
 * One language version of an article with its own slug and publication
 * state. A published translation becomes visible at `published_at`, which
 * may be scheduled in the future.
 *
 * @property int $id
 * @property int $article_id
 * @property string $locale
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $meta_description
 * @property string|null $seo_title
 * @property string|null $focus_keyword
 * @property bool $noindex
 * @property int|null $og_image_media_id
 * @property array<string, mixed>|null $body
 * @property string|null $body_markdown
 * @property PublicationStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $newsletter_sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Article $article
 * @property-read Collection<int, ArticleSlugRedirect> $slugRedirects
 */
#[Fillable(['locale', 'title', 'slug', 'excerpt', 'meta_description', 'seo_title', 'focus_keyword', 'noindex', 'og_image_media_id', 'body', 'body_markdown', 'status', 'published_at'])]
class ArticleTranslation extends Model
{
    /** @use HasFactory<ArticleTranslationFactory> */
    use HasFactory, Searchable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'noindex' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'noindex' => 'boolean',
            'og_image_media_id' => 'integer',
            'body' => JsonArray::class,
            'body_markdown' => 'string',
            'status' => PublicationStatus::class,
            'published_at' => 'datetime',
            'newsletter_sent_at' => 'datetime',
        ];
    }

    /**
     * Translations of a article in the trash are invisible everywhere: public
     * pages, sitemap, menus, lists and counts. Slug uniqueness is checked
     * directly in the database, so their slugs stay taken until the trash
     * is emptied. Trash screens read them with `withoutGlobalScope`.
     */
    public const string LIVE_PARENT_SCOPE = 'liveArticle';

    protected static function booted(): void
    {
        static::addGlobalScope(self::LIVE_PARENT_SCOPE, function (Builder $query): void {
            $query->whereHas('article');
        });
    }

    /**
     * Image shown when the address is shared; overrides every other image.
     *
     * @return BelongsTo<MediaAsset, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'og_image_media_id');
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    /**
     * Former slugs that permanently redirect to this translation.
     *
     * @return HasMany<ArticleSlugRedirect, $this>
     */
    public function slugRedirects(): HasMany
    {
        return $this->hasMany(ArticleSlugRedirect::class);
    }

    /**
     * Limit the query to translations visible to visitors now: published
     * and with a publication date that is not in the future.
     *
     * @param  Builder<ArticleTranslation>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', PublicationStatus::Published->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Whether the translation is marked as published (it may still be
     * scheduled for a future date).
     */
    public function isPublished(): bool
    {
        return $this->status === PublicationStatus::Published;
    }

    /**
     * Whether the translation is public right now: published and with a
     * publication date that is not in the future (see `scopePublished`).
     */
    public function isVisible(): bool
    {
        return $this->isPublished()
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    /**
     * Format of the stored content: markdown when `body_markdown` holds
     * text, otherwise the Tiptap JSON document in `body`.
     */
    public function contentFormat(): ContentFormat
    {
        return filled($this->body_markdown) ? ContentFormat::Markdown : ContentFormat::Tiptap;
    }

    /**
     * Text the public search matches. No `id`: a numeric search must not
     * find a record by its key.
     *
     * @return array<string, string|null>
     */
    public function toSearchableArray(): array
    {
        return [
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'body_markdown' => $this->body_markdown,
        ];
    }
}
