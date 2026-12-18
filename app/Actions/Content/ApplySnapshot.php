<?php

namespace App\Actions\Content;

use App\Actions\Navigation\GuardMenuItemParent;
use App\Contracts\Content\Snapshotable;
use App\Data\Home\HeroContentData;
use App\Enums\HomeSectionType;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\Article;
use App\Models\ContentBlock;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Support\Services\ServiceSlugs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelData\Data;

/**
 * Put the content of a snapshot back on a record: the texts of a page or an
 * article (with the layout and the sections of a page) and the content fields
 * of every {@see Snapshotable} record.
 *
 * The caller opens the transaction and keeps what this action must not do:
 * storing the version of the replaced content and the audit entry. A snapshot
 * that points at a record which no longer exists, or that would break a rule
 * of the record (a taken slug, the menu structure), is refused before
 * anything is written.
 */
class ApplySnapshot
{
    /**
     * Keys that never count as content: the change log compares what a step
     * changed, not when or by whom it was stored.
     *
     * @var list<string>
     */
    private const array IGNORED_KEYS = ['updated_at', 'position', 'created_by', 'updated_by'];

    public function __construct(
        private readonly GuardMenuItemParent $guard,
        private readonly ServiceSlugs $serviceSlugs,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
    ) {}

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException When the snapshot cannot be applied.
     */
    public function handle(Page|Article|(Snapshotable&Model) $record, array $snapshot, User $actor): void
    {
        // The change log adds the visibility of a record to its snapshots;
        // this action never changes it.
        unset($snapshot['_visibility']);

        /** @var Page|Article|(Snapshotable&Model) $locked */
        $locked = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

        $this->refuseUnrestorable($locked, $snapshot);

        // A restored slug must not leave a redirect that hides the page.
        $slugsBefore = $locked instanceof Service && $locked->published ? $this->serviceSlugs->of($locked) : [];

        if ($locked instanceof Snapshotable) {
            $locked->applyContentSnapshot($snapshot);
        } else {
            $this->restoreTranslations($locked, $snapshot);

            if ($locked instanceof Page) {
                $this->restoreSections($locked, $snapshot);
            }
        }

        $stamped = ['updated_at' => $locked->freshTimestamp()];

        if ($locked->getConnection()->getSchemaBuilder()->hasColumn($locked->getTable(), 'updated_by')) {
            $stamped['updated_by'] = $actor->id;
        }

        $locked->forceFill($stamped)->save();

        if ($slugsBefore !== []) {
            $this->redirectRenamedSlugs->handle('services.show', $slugsBefore, $this->serviceSlugs->of($locked), $actor);
        }
    }

    /**
     * Flattened keys that differ between two snapshots: `translations.<locale>.<field>`
     * for the texts of a record, the name of the key for everything else
     * (`sections` as a whole, `name`, `_visibility`…).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    public static function changedFields(array $before, array $after): array
    {
        $changed = [];

        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $key) {
            $key = (string) $key;

            if (in_array($key, self::IGNORED_KEYS, true)) {
                continue;
            }

            if ($key !== 'translations') {
                if (self::differs($before[$key] ?? null, $after[$key] ?? null)) {
                    $changed[] = $key;
                }

                continue;
            }

            $flatBefore = self::flattenTranslations($before[$key] ?? null);
            $flatAfter = self::flattenTranslations($after[$key] ?? null);

            if ($flatBefore === null && $flatAfter === null) {
                if (self::differs($before[$key] ?? null, $after[$key] ?? null)) {
                    $changed[] = $key;
                }

                continue;
            }

            foreach (array_unique([...array_keys($flatBefore ?? []), ...array_keys($flatAfter ?? [])]) as $flatKey) {
                if (self::differs($flatBefore[$flatKey] ?? null, $flatAfter[$flatKey] ?? null)) {
                    $changed[] = (string) $flatKey;
                }
            }
        }

        sort($changed, SORT_STRING);

        return $changed;
    }

    /**
     * @return array<string, mixed>|null Null when the value is not a map of
     *                                   language codes to their fields.
     */
    private static function flattenTranslations(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $flat = [];

        foreach ($value as $locale => $fields) {
            if (! is_array($fields)) {
                return null;
            }

            foreach ($fields as $field => $fieldValue) {
                $flat["translations.{$locale}.{$field}"] = $fieldValue;
            }
        }

        return $flat;
    }

    /**
     * Whether two snapshot values differ. A JSON column comes back from the
     * database and from the form with the keys in another order, so arrays are
     * compared after their keys are sorted; everything else strictly.
     */
    private static function differs(mixed $before, mixed $after): bool
    {
        if (is_array($before) || is_array($after)) {
            return self::canonical($before) !== self::canonical($after);
        }

        return $before !== $after;
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $canonical = [];

        foreach ($value as $key => $item) {
            $canonical[$key] = self::canonical($item);
        }

        if (! array_is_list($canonical)) {
            ksort($canonical, SORT_STRING);
        }

        return $canonical;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function restoreTranslations(Page|Article $record, array $snapshot): void
    {
        /** @var array<string, array<string, mixed>> $stored */
        $stored = $snapshot['translations'] ?? [];

        foreach ($record->translations()->get() as $translation) {
            if (! isset($stored[$translation->locale])) {
                continue;
            }

            $values = $stored[$translation->locale];

            // Revisions stored before markdown existed have no such key;
            // restoring them must not leave a markdown body behind.
            $translation->fill([...$values, 'body_markdown' => $values['body_markdown'] ?? null])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function restoreSections(Page $page, array $snapshot): void
    {
        if (is_string($snapshot['layout_mode'] ?? null)) {
            $page->layout_mode = $snapshot['layout_mode'];
        }

        $page->sections()->delete();

        /** @var list<array{content_block_id?: int|null, locale: string, type: string, position: int, enabled: bool, content: array<string, mixed>}> $sections */
        $sections = $snapshot['sections'] ?? [];

        foreach ($sections as $section) {
            $type = HomeSectionType::from($section['type']);

            $content = $type->contentClass()::from($section['content']);

            $page->sections()->create([
                'content_block_id' => $this->linkableBlock($section['content_block_id'] ?? null, $content),
                'locale' => $section['locale'],
                'type' => $type,
                'position' => $section['position'],
                'enabled' => $section['enabled'],
                'content' => $content,
            ]);
        }
    }

    /**
     * A restored section follows its block again only while their content is
     * equal; otherwise the next block edit would overwrite the restored text.
     */
    private function linkableBlock(?int $blockId, Data $content): ?int
    {
        $block = $blockId === null ? null : ContentBlock::query()->find($blockId);

        if ($block === null) {
            return null;
        }

        $blockContent = $block->content->toArray();
        $sectionContent = $content->toArray();
        if ($content instanceof HeroContentData && $block->content instanceof HeroContentData) {
            unset($blockContent['variant'], $sectionContent['variant']);
        }

        return $blockContent == $sectionContent ? $block->id : null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseUnrestorable(Page|Article|(Snapshotable&Model) $record, array $snapshot): void
    {
        if ($record instanceof Service) {
            $this->refuseMissingMedia($snapshot);
            $this->refuseTakenSlug($record, $snapshot);
        }

        if ($record instanceof MenuItem) {
            $this->refuseMissingTarget($snapshot);
            $this->refuseBrokenStructure($record, $snapshot);
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseMissingMedia(array $snapshot): void
    {
        foreach (['cover_media_id', 'og_image_media_id'] as $field) {
            $id = $snapshot[$field] ?? null;

            if (is_numeric($id) && ! MediaAsset::query()->whereKey((int) $id)->exists()) {
                throw ValidationException::withMessages([$field => __('validation.revisions.missing_target')]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseTakenSlug(Service $service, array $snapshot): void
    {
        $slug = $snapshot['slug'] ?? null;

        if (is_string($slug) && Service::query()->where('slug', $slug)->where('id', '!=', $service->id)->exists()) {
            throw ValidationException::withMessages(['slug' => __('validation.revisions.slug_taken')]);
        }

        $translations = $snapshot['translations'] ?? [];

        if (! is_array($translations)) {
            return;
        }

        foreach ($translations as $locale => $values) {
            $translationSlug = is_array($values) ? ($values['slug'] ?? null) : null;

            if (! is_string($translationSlug)) {
                continue;
            }

            $taken = ServiceTranslation::query()
                ->where('locale', $locale)
                ->where('slug', $translationSlug)
                ->where('service_id', '!=', $service->id)
                ->exists();

            if ($taken) {
                throw ValidationException::withMessages(['slug' => __('validation.revisions.slug_taken')]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseMissingTarget(array $snapshot): void
    {
        foreach ([['page_id', Page::class], ['article_id', Article::class]] as [$field, $model]) {
            $id = $snapshot[$field] ?? null;

            if (is_numeric($id) && ! $model::query()->whereKey((int) $id)->exists()) {
                throw ValidationException::withMessages([$field => __('validation.revisions.missing_target')]);
            }
        }
    }

    /**
     * The parent of the item stays as it is, so the restored type, menu and
     * language must still fit it.
     *
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseBrokenStructure(MenuItem $item, array $snapshot): void
    {
        $location = MenuLocation::tryFrom((string) ($snapshot['location'] ?? $item->location->value));
        $type = MenuItemType::tryFrom((string) ($snapshot['type'] ?? $item->type->value));

        if ($location === null || $type === null) {
            throw ValidationException::withMessages(['type' => __('validation.revisions.missing_target')]);
        }

        $locale = (string) ($snapshot['locale'] ?? $item->locale);

        $this->guard->handle($item->parent_id, $location, $locale, $type, $item);

        // The guard returns early for a top-level item, so a parent with
        // children could move to another menu or language and leave its
        // children behind.
        if (
            $item->parent_id === null
            && $item->children()->exists()
            && ($location !== $item->location || $locale !== $item->locale)
        ) {
            throw ValidationException::withMessages(['locale' => __('validation.navigation.parent_scope')]);
        }
    }
}
