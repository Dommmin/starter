<?php

namespace App\Actions\Import;

use App\Actions\Faqs\CreateFaq;
use App\Actions\Faqs\UpdateFaq;
use App\Actions\Projects\UpdateProject;
use App\Actions\Services\UpdateService;
use App\Actions\Settings\UpdateSiteSettings;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\Project;
use App\Models\Service;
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

        $current = $target === null ? null : $this->currentValues($target, $values);
        if ($targetId !== null && ($current === null || self::fingerprint($current) !== $record->content_hash)) {
            throw ValidationException::withMessages([$kind.'.'.$item['key'] => 'Conflict: managed record was edited or deleted.']);
        }
        if ($singleton && $targetId === null && DB::table('client_import_items')->where('kind', $kind)->where('target_id', SiteSetting::SINGLETON_ID)->exists()) {
            throw ValidationException::withMessages([$kind => 'This site belongs to a different project.']);
        }
        if (in_array($kind, ['service', 'project'], true)) {
            $this->assertSlugFree($kind, $item['key'], $values['slug'], $target);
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
                'service' => $this->saveService($target instanceof Service ? $target : null, $values),
                'project' => $this->saveProject($target instanceof Project ? $target : null, $values),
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
        $current = $target->only(array_keys($values));
        if ($target instanceof Project) {
            $current['services'] = $target->services()->pluck('services.id')->map(intval(...))->sort()->values()->all();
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
     * A slug owned by another record (made by hand or by another package)
     * is not taken over: the run stops before anything is written.
     */
    private function assertSlugFree(string $kind, string $itemKey, string $slug, ?Model $target): void
    {
        $taken = ($kind === 'service' ? Service::query() : Project::query())
            ->where('slug', $slug)
            ->when($target !== null, fn ($query) => $query->whereKeyNot($target?->getKey()))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages([$kind.'.'.$itemKey => 'The slug belongs to a record this package does not manage.']);
        }
    }

    /** @param array<string, mixed> $values */
    private function saveService(?Service $target, array $values): Service
    {
        return $target === null
            ? Service::query()->create($values)
            : $this->updateService->handle($target, $values, (string) $target->updated_at);
    }

    /** @param array<string, mixed> $values */
    private function saveProject(?Project $target, array $values): Project
    {
        $ids = $values['services'] ?? throw ValidationException::withMessages(['project' => 'A service of the package is missing.']);
        unset($values['services']);
        if ($target !== null) {
            return $this->updateProject->handle($target, $values, (string) $target->updated_at, ['services' => $ids]);
        }
        $created = Project::query()->create($values);
        $created->services()->sync($ids);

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
