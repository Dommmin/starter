<?php

namespace App\Actions\Content;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Navigation\GuardMenuItemParent;
use App\Contracts\Content\Snapshotable;
use App\Enums\AuditAction;
use App\Enums\MenuItemType;
use App\Enums\MenuLocation;
use App\Models\Article;
use App\Models\ContentRevision;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use App\Support\Services\ServiceSlugs;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bring back the content of an earlier revision of a service, faq, menu item
 * or home section. The publication state, the position and a menu parent stay
 * as they are now, and the replaced content is stored first, so a restore can
 * be undone.
 *
 * A version that points to a record which no longer exists, or that would
 * break a rule of the record (a taken slug, the menu structure), is refused
 * before anything is written.
 */
class RestoreRecordRevision
{
    public function __construct(
        private readonly ContentSnapshots $snapshots,
        private readonly RecordAuditEvent $audit,
        private readonly GuardMenuItemParent $guard,
        private readonly ServiceSlugs $serviceSlugs,
        private readonly RedirectRenamedSlugs $redirectRenamedSlugs,
    ) {}

    /**
     * @throws ValidationException When the revision cannot be applied.
     */
    public function handle(Snapshotable&Model $record, ContentRevision $revision, User $actor): void
    {
        DB::transaction(function () use ($record, $revision, $actor): void {
            /** @var Snapshotable&Model $locked */
            $locked = $record::query()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            $this->refuseUnrestorable($locked, $revision->snapshot);

            $this->snapshots->record($locked, $actor->id);

            // A restored slug must not leave a redirect that hides the page.
            $slugsBefore = $locked instanceof Service && $locked->published ? $this->serviceSlugs->of($locked) : [];

            $locked->applyContentSnapshot($revision->snapshot);
            $locked->forceFill(['updated_at' => $locked->freshTimestamp()])->save();

            if ($slugsBefore !== []) {
                $this->redirectRenamedSlugs->handle('services.show', $slugsBefore, $this->serviceSlugs->of($locked), $actor);
            }

            $this->audit->handle(
                AuditAction::RecordRevisionRestored,
                $locked,
                $actor,
                ['revision' => RecordAuditEvent::change(null, $revision->id)],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $snapshot
     *
     * @throws ValidationException
     */
    private function refuseUnrestorable(Snapshotable&Model $record, array $snapshot): void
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
