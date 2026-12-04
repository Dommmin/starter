<?php

namespace App\Actions\Projects;

use App\Actions\Content\SyncTranslations;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a project with optimistic locking on `updated_at`.
 */
class UpdateProject
{
    public function __construct(private readonly SyncTranslations $syncTranslations) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  array{services: list<int>}  $relationIds  Related ids per belongsToMany relation.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null leaves the stored ones.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Project $project, array $attributes, string $expectedUpdatedAt, array $relationIds, ?array $translations = null): Project
    {
        return DB::transaction(function () use ($project, $attributes, $expectedUpdatedAt, $relationIds, $translations): Project {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.projects.conflict'),
                ]);
            }

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();
            $locked->services()->sync($relationIds['services']);

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            return $locked;
        });
    }
}
