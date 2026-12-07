<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ProjectTranslationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One extra-language version of a project with its own slug. The project
 * keeps the default-language text; it is visible in this language only when
 * the project is published and this row exists.
 *
 * @property int $id
 * @property int $project_id
 * @property string $locale
 * @property string $name
 * @property string $problem
 * @property string $solution
 * @property string $outcome
 * @property string $slug
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Project $project
 */
#[Fillable(['locale', 'name', 'problem', 'solution', 'outcome', 'slug'])]
class ProjectTranslation extends Model
{
    /** @use HasFactory<ProjectTranslationFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
