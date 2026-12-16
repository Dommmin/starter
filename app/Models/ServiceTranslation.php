<?php

namespace App\Models;

use App\Casts\JsonArray;
use Carbon\CarbonImmutable;
use Database\Factories\ServiceTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

/**
 * One extra-language version of a service with its own slug. The service
 * keeps the default-language text; it is visible in this language only when
 * the service is published and this row exists.
 *
 * @property int $id
 * @property int $service_id
 * @property string $locale
 * @property string $name
 * @property string $description
 * @property array<string, mixed>|null $body
 * @property string $slug
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $noindex
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Service $service
 */
#[Fillable(['locale', 'name', 'description', 'body', 'slug', 'seo_title', 'seo_description', 'noindex'])]
class ServiceTranslation extends Model
{
    /** @use HasFactory<ServiceTranslationFactory> */
    use HasFactory, Searchable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => JsonArray::class,
            'noindex' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Service, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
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
}
