<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Enums\MediaStatus;
use Carbon\CarbonImmutable;
use Database\Factories\LeadMagnetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A file offered in exchange for a newsletter sign-up, with its own page.
 *
 * @property int $id
 * @property string $slug
 * @property array<string, array{title: string, description: string, cta_label: string}> $content Keyed by locale.
 * @property int|null $media_asset_id
 * @property int|null $cover_media_id
 * @property bool $enabled
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MediaAsset|null $file
 * @property-read MediaAsset|null $cover
 * @property-read Collection<int, LeadMagnetRequest> $requests
 * @property int $requests_count
 * @property int $confirmed_count
 * @property int $downloads_count
 */
#[Fillable(['slug', 'content', 'media_asset_id', 'cover_media_id', 'enabled', 'updated_by'])]
class LeadMagnet extends Model
{
    /** @use HasFactory<LeadMagnetFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'enabled' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'content' => JsonArray::class,
            'media_asset_id' => 'integer',
            'cover_media_id' => 'integer',
            'enabled' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function file(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }

    /**
     * @return BelongsTo<MediaAsset, $this>
     */
    public function cover(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'cover_media_id');
    }

    /**
     * @return HasMany<LeadMagnetRequest, $this>
     */
    public function requests(): HasMany
    {
        return $this->hasMany(LeadMagnetRequest::class);
    }

    /**
     * Texts in the locale, then any other language of the material.
     *
     * @return array{title?: string, description?: string, cta_label?: string}
     */
    public function contentIn(string $locale): array
    {
        return $this->content[$locale] ?? array_values($this->content ?? [])[0] ?? [];
    }

    /**
     * Title in the locale, then any other language of the material.
     */
    public function titleIn(string $locale): string
    {
        return (string) ($this->contentIn($locale)['title'] ?? '');
    }

    /**
     * Only a switched-on material with a scanned file may be sent or downloaded.
     */
    public function isDeliverable(): bool
    {
        return $this->enabled && $this->file?->hasPassedScan() === true;
    }

    /**
     * Materials a reader can be offered: the ones that can be delivered.
     *
     * @param  Builder<LeadMagnet>  $query
     */
    public function scopeOffered(Builder $query): void
    {
        $query->where('enabled', true)
            ->whereHas('file', fn (Builder $file): Builder => $file->where('status', MediaStatus::Clean));
    }
}
