<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Contracts\Content\Snapshotable;
use Carbon\CarbonImmutable;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Laravel\Scout\Searchable;

/**
 * Service managed in the administration panel.
 *
 * @property int $id
 * @property string $name
 * @property string $description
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
 * @property-read Collection<int, ServiceTranslation> $translations
 * @property-read Collection<int, Project> $projects
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'description', 'body', 'cover_media_id', 'slug', 'published', 'seo_title', 'seo_description', 'noindex', 'og_image_media_id'])]
class Service extends Model implements Snapshotable
{
    /** @use HasFactory<ServiceFactory> */
    use HasFactory, Searchable;

    /**
     * Content fields of the record itself; the publication state and the
     * position are not versioned.
     *
     * @var list<string>
     */
    private const array SNAPSHOT_FIELDS = [
        'name', 'description', 'body', 'cover_media_id', 'slug',
        'seo_title', 'seo_description', 'noindex', 'og_image_media_id',
    ];

    /**
     * Content fields of one translation, keyed by its locale.
     *
     * @var list<string>
     */
    private const array SNAPSHOT_TRANSLATION_FIELDS = [
        'name', 'description', 'body', 'slug', 'seo_title', 'seo_description', 'noindex',
    ];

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
     * Image of link previews; the cover when empty.
     *
     * @return BelongsTo<MediaAsset, $this>
     */
    public function ogImage(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'og_image_media_id');
    }

    /**
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'project_service');
    }

    /**
     * Extra-language versions; the record itself holds the default language.
     *
     * @return HasMany<ServiceTranslation, $this>
     */
    public function translations(): HasMany
    {
        return $this->hasMany(ServiceTranslation::class);
    }

    /**
     * The version in one extra language from the loaded `translations`
     * (strict mode forbids lazy loading here), or null.
     */
    public function translation(string $locale): ?ServiceTranslation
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
            'description' => $this->description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toContentSnapshot(): array
    {
        $snapshot = [];
        foreach (self::SNAPSHOT_FIELDS as $field) {
            $snapshot[$field] = $this->getAttribute($field);
        }

        $translations = [];
        foreach ($this->translations()->orderBy('locale')->get() as $translation) {
            $values = [];
            foreach (self::SNAPSHOT_TRANSLATION_FIELDS as $field) {
                $values[$field] = $translation->getAttribute($field);
            }

            $translations[$translation->locale] = $values;
        }

        return [...$snapshot, 'translations' => $translations];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function applyContentSnapshot(array $snapshot): void
    {
        $this->fill(Arr::only($snapshot, self::SNAPSHOT_FIELDS));

        $translations = $snapshot['translations'] ?? [];
        if (! is_array($translations)) {
            return;
        }

        $this->translations()->whereNotIn('locale', array_keys($translations))->delete();

        foreach ($translations as $locale => $values) {
            if (is_array($values)) {
                $this->translations()->updateOrCreate(['locale' => $locale], Arr::only($values, self::SNAPSHOT_TRANSLATION_FIELDS));
            }
        }
    }
}
