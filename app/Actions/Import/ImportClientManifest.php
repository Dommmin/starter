<?php

namespace App\Actions\Import;

use App\Actions\Faqs\CreateFaq;
use App\Actions\Faqs\UpdateFaq;
use App\Actions\Settings\UpdateSiteSettings;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\SiteSetting;
use App\Support\Import\ClientManifest;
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
        $query = $kind === 'faq' ? Faq::query() : SiteSetting::query();
        if ($write) {
            $query->lockForUpdate();
        }
        $target = $query->whereKey($kind === 'faq' ? $targetId : SiteSetting::SINGLETON_ID)->first();
        $values = $item['values'];
        if ($kind === 'logo') {
            $media = MediaAsset::query()->usableImages()->where('checksum', $values['checksum'])->orderBy('id');
            $logoId = ($write ? $media->lockForUpdate() : $media)->value('id');
            if ($logoId === null) {
                throw ValidationException::withMessages(['business.logo' => 'Import the matching image in DAM and wait for its public variants.']);
            }
            $values = ['logo_media_id' => (int) $logoId];
        }

        $current = $target?->only(array_keys($values));
        if ($targetId !== null && ($current === null || self::fingerprint($current) !== $record->content_hash)) {
            throw ValidationException::withMessages([$kind.'.'.$item['key'] => 'Conflict: managed record was edited or deleted.']);
        }
        if ($kind !== 'faq' && $targetId === null && DB::table('client_import_items')->where('kind', $kind)->where('target_id', SiteSetting::SINGLETON_ID)->exists()) {
            throw ValidationException::withMessages([$kind => 'This site belongs to a different project.']);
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
                default => $this->saveFaq($target instanceof Faq ? $target : null, $values),
            };
        }
        $mapping->update(['target_id' => $target->getKey(), 'content_hash' => self::fingerprint($target->only(array_keys($values))), 'state' => 'applied']);

        return $action;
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
