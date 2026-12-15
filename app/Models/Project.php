<?php

namespace App\Models;

use App\Casts\JsonArray;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;

/**
 * Project managed in the administration panel.
 *
 * @property int $id
 * @property string $name
 * @property string|null $problem
 * @property string|null $solution
 * @property string|null $outcome
 * @property array<string, mixed>|null $body
 * @property int|null $cover_media_id
 * @property string $slug
 * @property bool $published
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $noindex
 * @property int|null $og_image_media_id
 * @property int $position
 * @property-read MediaAsset|null $ogImage
 * @property-read MediaAsset|null $cover
 * @property-read Collection<int, ProjectTranslation> $translations
 * @property-read Collection<int, Service> $services
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'problem', 'solution', 'outcome', 'body', 'cover_media_id', 'slug', 'published', 'seo_title', 'seo_description', 'noindex', 'og_image_media_id'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, Searchable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => JsonArray::class,
            'published' => 'boolean',
            'noindex' => 'boolean',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    /**
     * @return BelongsToMany<Service, $this>
     */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'project_service');
    }

    /**
     * Image of link previews; the cover when empty.
     *
     * @return BelongsTo<MediaAsset, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'og_image_media_id');
    }

    /**
     * Extra-language versions; the record itself holds the default language.
     *
     * @return HasMany<ProjectTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(ProjectTranslation::class);
    }

    /**
     * The version in one extra language from the loaded `translations`
     * (strict mode forbids lazy loading here), or null.
     */
    public function translation(string $locale): ?ProjectTranslation
    {
        return $this->translations->firstWhere('locale', $locale);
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
            'name' => $this->name,
            'problem' => $this->problem,
            'solution' => $this->solution,
            'outcome' => $this->outcome,
        ];
    }
}
