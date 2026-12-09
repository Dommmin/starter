<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Enums\ContentFormat;
use App\Enums\PublicationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\PageTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;

/**
 * One language version of a page with its own slug and publication state.
 *
 * @property int $id
 * @property int $page_id
 * @property string $locale
 * @property string $title
 * @property string $slug
 * @property string|null $meta_description
 * @property string|null $seo_title
 * @property string|null $focus_keyword
 * @property bool $noindex
 * @property int|null $og_image_media_id
 * @property array<string, mixed>|null $body
 * @property string|null $body_markdown
 * @property PublicationStatus $status
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Page $page
 * @property-read Collection<int, PageSlugRedirect> $slugRedirects
 */
#[Fillable(['locale', 'title', 'slug', 'meta_description', 'seo_title', 'focus_keyword', 'noindex', 'og_image_media_id', 'body', 'body_markdown', 'status', 'published_at'])]
class PageTranslation extends Model
{
    /** @use HasFactory<PageTranslationFactory> */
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
        ];
    }

    /**
     * Translations of a page in the trash are invisible everywhere: public
     * pages, sitemap, menus, lists and counts. Slug uniqueness is checked
     * directly in the database, so their slugs stay taken until the trash
     * is emptied. Trash screens read them with `withoutGlobalScope`.
     */
    public const string LIVE_PARENT_SCOPE = 'livePage';

    protected static function booted(): void
    {
        static::addGlobalScope(self::LIVE_PARENT_SCOPE, function (Builder $query): void {
            $query->whereHas('page');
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
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    /**
     * Former slugs that permanently redirect to this translation.
     *
     * @return HasMany<PageSlugRedirect, $this>
     */
    public function slugRedirects(): HasMany
    {
        return $this->hasMany(PageSlugRedirect::class);
    }

    /**
     * Limit the query to translations visible to visitors.
     *
     * @param  Builder<PageTranslation>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', PublicationStatus::Published->value);
    }

    public function isPublished(): bool
    {
        return $this->status === PublicationStatus::Published;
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
            'meta_description' => $this->meta_description,
            'body_markdown' => $this->body_markdown,
        ];
    }
}
