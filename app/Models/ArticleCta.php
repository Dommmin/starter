<?php

namespace App\Models;

use App\Casts\JsonArray;
use Carbon\CarbonImmutable;
use Database\Factories\ArticleCtaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Call to action shown under articles, chosen by tag or as the default.
 *
 * @property int $id
 * @property array<string, array{title: string, text: string, button_label: string, url: string}> $content Keyed by locale.
 * @property bool $is_default
 * @property bool $enabled
 * @property int $sort_order
 * @property int|null $lead_magnet_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Tag> $tags
 */
#[Fillable(['content', 'is_default', 'enabled', 'sort_order', 'lead_magnet_id'])]
class ArticleCta extends Model
{
    /** @use HasFactory<ArticleCtaFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_default' => false,
        'enabled' => true,
        'sort_order' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => JsonArray::class,
            'is_default' => 'boolean',
            'enabled' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('slug');
    }

    /**
     * The material whose form the CTA shows instead of a link.
     *
     * @return BelongsTo<LeadMagnet, $this>
     */
    public function leadMagnet(): BelongsTo
    {
        return $this->belongsTo(LeadMagnet::class);
    }

    /**
     * Title in the locale, then the fallback locale, then any language.
     */
    public function titleIn(string $locale, string $fallback): string
    {
        $content = $this->content[$locale] ?? $this->content[$fallback] ?? array_values($this->content)[0] ?? null;

        return (string) ($content['title'] ?? '');
    }
}
