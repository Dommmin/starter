<?php

namespace App\Actions\Projects;

use App\Actions\Content\RedirectRenamedSlugs;
use App\Actions\Content\SyncTranslations;
use App\Models\Project;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Update a project with optimistic locking on `updated_at`.
 */
class UpdateProject
{
    public function __construct(
        private readonly SyncTranslations $syncTranslations,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
        private readonly LocalizationConfig $config,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated field values.
     * @param  string  $expectedUpdatedAt  Version the form was loaded with.
     * @param  array{services: list<int>}  $relationIds  Related ids per belongsToMany relation.
     * @param  array<string, array<string, mixed>>|null  $translations  Other-language versions by language code; null leaves the stored ones.
     * @param  User|null  $actor  Who renamed it; with an actor, old public addresses of a published record redirect to the new ones.
     *
     * @throws ValidationException When the record changed in the meantime (`conflict`).
     */
    public function handle(Project $project, array $attributes, string $expectedUpdatedAt, array $relationIds, ?array $translations = null, ?User $actor = null): Project
    {
        return DB::transaction(function () use ($project, $attributes, $expectedUpdatedAt, $relationIds, $translations, $actor): Project {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.projects.conflict'),
                ]);
            }

            $slugsBefore = $locked->published ? $this->slugs($locked) : [];

            $locked->fill($attributes)
                ->forceFill(['updated_at' => $locked->freshTimestamp()])
                ->save();
            $locked->services()->sync($relationIds['services']);

            if ($translations !== null) {
                $this->syncTranslations->handle($locked->translations(), $translations);
            }

            if ($actor !== null) {
                $this->redirectRenamedSlugs->handle('projects.show', $slugsBefore, $this->slugs($locked), $actor);
            }

            return $locked;
        });
    }

    /**
     * Public slug of each language the record exists in.
     *
     * @return array<string, string>
     */
    private function slugs(Project $project): array
    {
        /** @var array<string, string> $translated */
        $translated = $project->translations()->pluck('slug', 'locale')->all();

        return [$this->config->getPublicDefault() => $project->slug, ...$translated];
    }
}
