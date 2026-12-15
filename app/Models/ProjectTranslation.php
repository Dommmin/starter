<?php

namespace App\Models;

use App\Casts\JsonArray;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Scout\Searchable;

/**
 * One extra-language version of a project with its own slug. The project
 * keeps the default-language text; it is visible in this language only when
 * the project is published and this row exists.
 *
 * @property int $id
 * @property int $project_id
 * @property string $locale
 * @property string $name
 * @property string|null $problem
 * @property string|null $solution
 * @property string|null $outcome
 * @property array<string, mixed>|null $body
 * @property string $slug
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property bool $noindex
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 */
#[Fillable(['locale', 'name', 'problem', 'solution', 'outcome', 'body', 'slug', 'seo_title', 'seo_description', 'noindex'])]
class ProjectTranslation extends Model
{
    /** @use HasFactory<ProjectTranslationFactory> */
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
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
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
