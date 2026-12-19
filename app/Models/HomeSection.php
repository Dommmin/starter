<?php

namespace App\Models;

use App\Casts\HomeSectionContent;
use App\Contracts\Content\Snapshotable;
use App\Enums\HomeSectionType;
use Carbon\CarbonImmutable;
use Database\Factories\HomeSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\LaravelData\Data;

/**
 * One section of the public home page in one locale. Every public locale has
 * exactly one section of each type (unique locale + type); `content` is the
 * closed Data schema of the type (see HomeSectionType::contentClass()).
 *
 * `type` must be listed before `content` when filling, because the cast
 * picks the content schema by type.
 *
 * @property int $id
 * @property string $locale
 * @property HomeSectionType $type
 * @property int $position
 * @property bool $enabled
 * @property Data $content
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['locale', 'type', 'position', 'enabled', 'content'])]
class HomeSection extends Model implements Snapshotable
{
    /** @use HasFactory<HomeSectionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => HomeSectionType::class,
            'position' => 'integer',
            'enabled' => 'boolean',
            'content' => HomeSectionContent::class,
        ];
    }

    /**
     * The section content with the locale and type it belongs to; the
     * visibility and the position are not versioned.
     *
     * @return array<string, mixed>
     */
    public function toContentSnapshot(): array
    {
        return [
            'locale' => $this->locale,
            'type' => $this->type->value,
            'content' => $this->content->toArray(),
        ];
    }

    /**
     * Only the content is put back: the locale and the type identify the
     * section and its content schema.
     *
     * @param  array<string, mixed>  $snapshot
     */
    public function applyContentSnapshot(array $snapshot): void
    {
        $content = $snapshot['content'] ?? null;

        if (is_array($content)) {
            $this->content = $this->type->contentClass()::from($content);
        }
    }
}
