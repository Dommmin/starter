<?php

namespace App\Actions\Import;

use App\Actions\Content\SyncTranslations;
use App\Actions\Faqs\CreateFaq;
use App\Actions\Faqs\UpdateFaq;
use App\Actions\Projects\UpdateProject;
use App\Actions\Services\UpdateService;
use App\Actions\Settings\UpdateSiteSettings;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\SiteSetting;
use App\Support\Import\ClientManifest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Item array{kind: string, key: string, values: array<string, mixed>}
 * @phpstan-type Result array{kind: string, key: string, action: string}
 */
final class ImportClientManifest
{
    public function __construct(
        private readonly ClientManifest $reader,
        private readonly UpdateSiteSettings $settings,
        private readonly CreateFaq $createFaq,
        private readonly UpdateFaq $updateFaq,
        private readonly UpdateService $updateService,
        private readonly UpdateProject $updateProject,
        private readonly SyncTranslations $syncTranslations,
    ) {}

    /** @return list<Result> */
    public function handle(string $path, bool $dryRun): array
    {
        $manifest = $this->reader->read($path);
        $run = function (bool $write) use ($manifest): array {
            $result = [];
            foreach ($manifest['items'] as $item) {
                $action = $this->process($manifest['project'], $item, $write);
                $result[] = ['kind' => $item['kind'], 'key' => $item['key'], 'action' => $action];
            }

            return $result;
        };

        return $dryRun ? $run(false) : DB::transaction(fn (): array => $run(true), attempts: 3);
    }

    /** @param Item $item */
    private function process(string $project, array $item, bool $write): string
    {
        $kind = $item['kind'];
        $key = ['project' => $project, 'kind' => $kind, 'item_key' => $item['key']];
        $mapping = DB::table('client_import_items')->where($key);
        if ($write) {
            $mapping->insertOrIgnore($key);
            $mapping->lockForUpdate();
        }
        $record = $mapping->first();
        $targetId = $record?->target_id;
        $query = match ($kind) {
            'faq' => Faq::query(),
            'service' => Service::query(),
            'project' => Project::query(),
            default => SiteSetting::query(),
        };
        if ($write) {
            $query->lockForUpdate();
        }
        $singleton = in_array($kind, ['brand', 'logo'], true);
        $target = $query->whereKey($singleton ? SiteSetting::SINGLETON_ID : $targetId)->first();
        $values = match ($kind) {
            'logo' => ['logo_media_id' => $this->mediaId($item['values']['checksum'], $write, 'business.logo')],
            'service', 'project' => $this->catalogValues($project, $item, $write),
            default => $item['values'],
        };

        // No `translations` in the package: compare and keep what is stored.
        $keepTranslations = array_key_exists('translations', $values) && $values['translations'] === null;
        if ($keepTranslations) {
            $values['translations'] = $target instanceof Service || $target instanceof Project ? $this->currentTranslations($target) : [];
        }

        $current = $target === null ? null : $this->currentValues($target, $values);
        if ($targetId !== null && ($current === null || self::fingerprint($current) !== $record->content_hash)) {
            throw ValidationException::withMessages([$kind.'.'.$item['key'] => 'Conflict: managed record was edited or deleted.']);
        }
        if ($singleton && $targetId === null && DB::table('client_import_items')->where('kind', $kind)->where('target_id', SiteSetting::SINGLETON_ID)->exists()) {
            throw ValidationException::withMessages([$kind => 'This site belongs to a different project.']);
        }
        if (in_array($kind, ['service', 'project'], true)) {
            $this->assertSlugFree($kind, $item['key'], $values, $target);
        }
        if ($kind === 'faq' && $values['position'] === null && $target instanceof Faq) {
            $values['position'] = $target->position;
        }
        $action = match (true) {
            $current === null => 'create',
            $current !== $values => 'update',
            $targetId === null => 'adopt',
            default => 'skip',
        };
        if (! $write || $action === 'skip') {
            return $action;
        }
        if ($action !== 'adopt') {
            $target = match ($kind) {
                'brand' => $this->settings->updateSiteName($values['site_name']),
                'logo' => $this->settings->updateLogo($values['logo_media_id']),
                'service' => $this->saveService($target instanceof Service ? $target : null, $values, $keepTranslations),
                'project' => $this->saveProject($target instanceof Project ? $target : null, $values, $keepTranslations),
                default => $this->saveFaq($target instanceof Faq ? $target : null, $values),
            };
        }
        $mapping->update(['target_id' => $target->getKey(), 'content_hash' => self::fingerprint($this->currentValues($target, $values)), 'state' => 'applied']);

        return $action;
    }

    /**
     * Stored form of a service or project item: the cover checksum becomes a
     * DAM id, the project's service keys become ids of the services this
     * package manages. `services` is null while a service of the package
     * does not exist yet (a dry run); a write always runs after it.
     *
     * @param  Item  $item
     * @return array<string, mixed>
     */
    private function catalogValues(string $project, array $item, bool $write): array
    {
        $values = $item['values'];
        $checksum = $values['cover'];
        unset($values['cover']);
        $values['cover_media_id'] = $checksum === null ? null : $this->mediaId($checksum, $write, $item['kind'].'s.'.$item['key'].'.cover');

        if ($item['kind'] === 'project') {
            $keys = $values['services'];
            $ids = DB::table('client_import_items')->where('project', $project)->where('kind', 'service')
                ->whereIn('item_key', $keys)->whereNotNull('target_id')->pluck('target_id')->map(intval(...))->sort()->values()->all();
            $values['services'] = count($ids) === count($keys) ? $ids : null;
        }

        return $values;
    }

    /**
     * Values of the stored record in the shape of the item `$values`, for
     * the plan and for the conflict fingerprint.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function currentValues(Model $target, array $values): array
    {
        $current = [];

        foreach (array_keys($values) as $field) {
            $current[$field] = match (true) {
                $field === 'translations' && ($target instanceof Service || $target instanceof Project) => $this->currentTranslations($target),
                $field === 'services' && $target instanceof Project => $target->services()->pluck('services.id')->map(intval(...))->sort()->values()->all(),
                default => $target->getAttribute($field),
            };
        }

        return $current;
    }

    /**
     * Stored translations in the shape of an item's `translations`: every
     * text field plus the slug, so a hand-added language or a hand-edited
     * field never matches.
     *
     * @return array<string, array<string, mixed>>
     */
    private function currentTranslations(Service|Project $target): array
    {
        $fields = $target instanceof Service ? ['name', 'description', 'slug'] : ['name', 'problem', 'solution', 'outcome', 'slug'];
        $current = [];

        foreach ($target->translations()->orderBy('locale')->get() as $translation) {
            $current[$translation->locale] = $translation->only($fields);
        }

        return $current;
    }

    private function mediaId(string $checksum, bool $write, string $field): int
    {
        $media = MediaAsset::query()->usableImages()->where('checksum', $checksum)->orderBy('id');
        $id = ($write ? $media->lockForUpdate() : $media)->value('id');
        if ($id === null) {
            throw ValidationException::withMessages([$field => 'Import the matching image in DAM and wait for its public variants.']);
        }

        return (int) $id;
    }

    /**
     * A slug (of the default language or of a translation) owned by another
     * record, made by hand or by another package, is not taken over: the run
     * stops before anything is written.
     *
     * @param  array<string, mixed>  $values
     */
    private function assertSlugFree(string $kind, string $itemKey, array $values, ?Model $target): void
    {
        $taken = ($kind === 'service' ? Service::query() : Project::query())
            ->where('slug', $values['slug'])
            ->when($target !== null, fn ($query) => $query->whereKeyNot($target?->getKey()))
            ->exists();
        $translations = $kind === 'service' ? ServiceTranslation::query() : ProjectTranslation::query();
        $foreignKey = $kind.'_id';

        foreach ($values['translations'] as $locale => $translation) {
            $taken = $taken || (clone $translations)->where('locale', $locale)->where('slug', $translation['slug'])
                ->when($target !== null, fn ($query) => $query->where($foreignKey, '!=', $target?->getKey()))
                ->exists();
        }

        if ($taken) {
            throw ValidationException::withMessages([$kind.'.'.$itemKey => 'The slug belongs to a record this package does not manage.']);
        }
    }

    /** @param array<string, mixed> $values */
    private function saveService(?Service $target, array $values, bool $keepTranslations): Service
    {
        $translations = $keepTranslations ? null : $values['translations'];
        unset($values['translations']);

        if ($target !== null) {
            return $this->updateService->handle($target, $values, (string) $target->updated_at, $translations);
        }

        $created = Service::query()->create($values);
        $this->syncTranslations->handle($created->translations(), $translations ?? []);

        return $created;
    }

    /** @param array<string, mixed> $values */
    private function saveProject(?Project $target, array $values, bool $keepTranslations): Project
    {
        $ids = $values['services'] ?? throw ValidationException::withMessages(['project' => 'A service of the package is missing.']);
        $translations = $keepTranslations ? null : $values['translations'];
        unset($values['services'], $values['translations']);
        if ($target !== null) {
            return $this->updateProject->handle($target, $values, (string) $target->updated_at, ['services' => $ids], $translations);
        }
        $created = Project::query()->create($values);
        $created->services()->sync($ids);
        $this->syncTranslations->handle($created->translations(), $translations ?? []);

        return $created;
    }

    /** @param array<string, mixed> $values */
    private function saveFaq(?Faq $target, array $values): Faq
    {
        $attributes = [
            'question' => (string) $values['question'], 'answer' => (string) $values['answer'],
            'locale' => $values['locale'], 'position' => $values['position'], 'published' => (bool) $values['published'],
        ];

        return $target === null
            ? $this->createFaq->handle($attributes)
            : $this->updateFaq->handle($target, $attributes, (string) $target->updated_at);
    }

    /** @param array<string, mixed> $values */
    private static function fingerprint(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
