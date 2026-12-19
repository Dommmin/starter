<?php

namespace App\Actions\ChangeLog;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Content\ApplySnapshot;
use App\Actions\Content\DeleteArticle;
use App\Actions\Content\DeletePage;
use App\Actions\Content\UpdateArticle;
use App\Actions\Content\UpdatePage;
use App\Actions\Faqs\UpdateFaq;
use App\Actions\Home\ToggleHomeSection;
use App\Actions\Services\UpdateService;
use App\Data\ChangeLog\PublishOutcomeData;
use App\Data\Content\ArticleTranslationInputData;
use App\Data\Content\PageTranslationInputData;
use App\Enums\AuditAction;
use App\Enums\ChangeOperation;
use App\Enums\ChangeSetStatus;
use App\Enums\ChatRunStatus;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ChangeEntry;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\Faq;
use App\Models\HomeSection;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\Service;
use App\Models\User;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Content\ContentSnapshots;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Make the drafts of a set visible to visitors, in one transaction: new
 * pages and articles become published, hidden services, FAQ questions and
 * home sections become visible, hidden menu items are shown.
 *
 * A published page or article the set changed through a working copy keeps
 * its address and its publication state: the content of the copy is written
 * on the live record and the copy goes to the trash. A live record a person
 * changed after the copy was made is never overwritten in silence: its entry
 * is reported as a conflict and skipped. An entry the person may not publish
 * is refused; the other entries are still published.
 *
 * Every record is published once, however many entries the set holds for it:
 * the later entries of a working copy belong to the copy and never become a
 * second live page.
 */
class PublishChangeSet
{
    public function __construct(
        private readonly ChangeRecorder $recorder,
        private readonly ApplySnapshot $apply,
        private readonly ContentSnapshots $snapshots,
        private readonly UpdatePage $updatePage,
        private readonly UpdateArticle $updateArticle,
        private readonly UpdateService $updateService,
        private readonly UpdateFaq $updateFaq,
        private readonly ToggleHomeSection $toggleHomeSection,
        private readonly DeletePage $deletePage,
        private readonly DeleteArticle $deleteArticle,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function handle(ChangeSet $set, User $actor): PublishOutcomeData
    {
        // The controller authorizes the request; the action never publishes
        // a set of another user on its own.
        if ($actor->cannot('publish', $set)) {
            throw new AuthorizationException;
        }

        return DB::transaction(function () use ($set, $actor): PublishOutcomeData {
            // A double submit waits here for the first one and then sees the
            // set closed: the status is read from the locked row.
            $set = ChangeSet::query()->lockForUpdate()->findOrFail($set->id);

            if ($set->status !== ChangeSetStatus::Open) {
                throw ValidationException::withMessages(['set' => __('admin.changeSets.notOpen')]);
            }

            // The chat message that opened the set may still be writing into it.
            if ($this->hasActiveRun($set)) {
                throw ValidationException::withMessages(['set' => __('admin.changeSets.busy')]);
            }

            $entries = $this->units($set->entries()->get());

            $published = [];
            $conflicts = [];
            $refused = [];

            // Pages and articles first, menu items last: an item is shown
            // only when the record it points to is visible.
            $blocked = [];

            foreach ([$this->content($entries), $this->records($entries), $this->menuItems($entries)] as $group) {
                foreach ($group as $entry) {
                    $result = $this->publishEntry($entry, $set, $actor, $blocked);

                    if ($result['outcome'] === 'published') {
                        $published[] = $entry->id;

                        // Undo needs to know the set itself made this record
                        // public: a later publication by a person stays a
                        // conflict.
                        $entry->forceFill(['after' => [...($entry->after ?? []), '_published_by_set' => true]])->save();

                        continue;
                    }

                    if ($result['outcome'] === 'conflict') {
                        $conflicts[] = ['entryId' => $entry->id, 'fields' => $result['fields'] ?? []];
                    } else {
                        $refused[] = ['entryId' => $entry->id, 'reason' => $result['reason'] ?? 'invalid'];
                    }

                    $this->block($entry, $blocked);
                }
            }

            // A set nothing of which could be published stays open: the
            // person can try again or discard it.
            if ($published === []) {
                return new PublishOutcomeData($published, $conflicts, $refused);
            }

            $set->forceFill(['status' => ChangeSetStatus::Published])->save();

            $this->audit->handle(AuditAction::ChangeSetPublished, $set, $actor, [
                'published' => RecordAuditEvent::change(null, count($published)),
                'conflicts' => RecordAuditEvent::change(null, count($conflicts)),
                'refused' => RecordAuditEvent::change(null, count($refused)),
            ]);

            return new PublishOutcomeData($published, $conflicts, $refused);
        });
    }

    /**
     * A chat message that is still queued or running may write into the set.
     */
    private function hasActiveRun(ChangeSet $set): bool
    {
        return ChatMessageRun::query()
            ->where('change_set_id', $set->id)
            ->whereIn('status', [ChatRunStatus::Queued->value, ChatRunStatus::Running->value])
            ->exists();
    }

    /**
     * One entry per record, in the order the records were first touched. The
     * later entries of a record belong to the first one: a working copy the
     * chat changed again is published through the entry that made it, and a
     * record is never published twice.
     *
     * @param  Collection<int, ChangeEntry>  $entries
     * @return list<ChangeEntry>
     */
    private function units(Collection $entries): array
    {
        $units = [];

        foreach ($entries as $entry) {
            $key = $entry->subject_type.':'.$entry->subject_id;

            if (! isset($units[$key])) {
                $units[$key] = $entry;

                continue;
            }

            // The entry that made the working copy carries the original; a
            // later entry of the copy never does.
            if (is_numeric($entry->after['_working_copy_of'] ?? null)) {
                $units[$key] = $entry;
            }
        }

        return array_values($units);
    }

    /**
     * Entries of pages and articles, in the order they were recorded.
     *
     * @param  list<ChangeEntry>  $entries
     * @return list<ChangeEntry>
     */
    private function content(array $entries): array
    {
        $types = [(new Page)->getMorphClass(), (new Article)->getMorphClass()];

        return array_values(array_filter($entries, fn (ChangeEntry $entry): bool => in_array($entry->subject_type, $types, true)));
    }

    /**
     * Entries of services, FAQ questions and home sections.
     *
     * @param  list<ChangeEntry>  $entries
     * @return list<ChangeEntry>
     */
    private function records(array $entries): array
    {
        $types = [(new Service)->getMorphClass(), (new Faq)->getMorphClass(), (new HomeSection)->getMorphClass()];

        return array_values(array_filter($entries, fn (ChangeEntry $entry): bool => in_array($entry->subject_type, $types, true)));
    }

    /**
     * @param  list<ChangeEntry>  $entries
     * @return list<ChangeEntry>
     */
    private function menuItems(array $entries): array
    {
        $type = (new MenuItem)->getMorphClass();

        return array_values(array_filter($entries, fn (ChangeEntry $entry): bool => $entry->subject_type === $type));
    }

    /**
     * A page or an article whose entry was not published must not be pointed
     * at by a menu item of the same set: the item stays hidden. The ids are
     * kept apart per type, so a page never blocks an article.
     *
     * @param  array<string, list<int>>  $blocked
     */
    private function block(ChangeEntry $entry, array &$blocked): void
    {
        $types = [(new Page)->getMorphClass(), (new Article)->getMorphClass()];

        if (! in_array($entry->subject_type, $types, true)) {
            return;
        }

        $blocked[$entry->subject_type][] = $entry->subject_id;
        $original = $entry->after['_working_copy_of'] ?? null;

        if (is_numeric($original)) {
            $blocked[$entry->subject_type][] = (int) $original;
        }
    }

    /**
     * One entry per savepoint: an entry that is refused leaves none of its
     * writes behind, whatever it had done before it failed.
     *
     * @param  array<string, list<int>>  $blocked
     * @return array{outcome: string, fields?: list<string>, reason?: string}
     */
    private function publishEntry(ChangeEntry $entry, ChangeSet $set, User $actor, array $blocked): array
    {
        try {
            return DB::transaction(fn (): array => $this->publish($entry, $set, $actor, $blocked));
        } catch (ValidationException $exception) {
            return $this->refused($this->reason($exception));
        } catch (ModelNotFoundException) {
            return $this->refused('missing');
        }
    }

    /**
     * @param  array<string, list<int>>  $blocked
     * @return array{outcome: string, fields?: list<string>, reason?: string}
     */
    private function publish(ChangeEntry $entry, ChangeSet $set, User $actor, array $blocked): array
    {
        $class = Relation::getMorphedModel($entry->subject_type) ?? $entry->subject_type;

        return match ($class) {
            Page::class => $this->publishPage($entry, $set, $actor),
            Article::class => $this->publishArticle($entry, $set, $actor),
            Service::class => $this->publishService($entry, $actor),
            Faq::class => $this->publishFaq($entry, $actor),
            HomeSection::class => $this->publishHomeSection($entry, $actor),
            MenuItem::class => $this->publishMenuItem($entry, $actor, $blocked),
            default => $this->refused('unsupported'),
        };
    }

    /**
     * @return array{outcome: string, fields?: list<string>, reason?: string}
     */
    private function publishPage(ChangeEntry $entry, ChangeSet $set, User $actor): array
    {
        $originalId = $entry->after['_working_copy_of'] ?? null;
        $page = Page::withTrashed()->whereKey($entry->subject_id)->first();

        if (is_numeric($originalId)) {
            $original = Page::withTrashed()->whereKey((int) $originalId)->first();

            if ($page === null || $original === null) {
                return $this->refused('missing');
            }

            return $this->publishWorkingCopy($entry, $set, $actor, $page, $original);
        }

        if ($page === null || $page->trashed()) {
            return $this->refused('missing');
        }

        // The working copy of another set is published only through that
        // set, onto its original: never as a second live record.
        if ($this->isWorkingCopyOfAnotherSet($entry)) {
            return $this->refused('working_copy_elsewhere');
        }

        if ($actor->cannot('publish', Page::class) || $actor->cannot('update', $page)) {
            return $this->refused('forbidden');
        }

        $translations = $this->pageInputs($page);

        if ($translations === []) {
            return $this->refused('empty');
        }

        $this->updatePage->handle($page, $actor, $translations, array_keys($translations), $this->version($page));

        return ['outcome' => 'published'];
    }

    /**
     * @return array{outcome: string, fields?: list<string>, reason?: string}
     */
    private function publishArticle(ChangeEntry $entry, ChangeSet $set, User $actor): array
    {
        $originalId = $entry->after['_working_copy_of'] ?? null;
        $article = Article::withTrashed()->whereKey($entry->subject_id)->first();

        if (is_numeric($originalId)) {
            $original = Article::withTrashed()->whereKey((int) $originalId)->first();

            if ($article === null || $original === null) {
                return $this->refused('missing');
            }

            return $this->publishWorkingCopy($entry, $set, $actor, $article, $original);
        }

        if ($article === null || $article->trashed()) {
            return $this->refused('missing');
        }

        // The working copy of another set is published only through that
        // set, onto its original: never as a second live record.
        if ($this->isWorkingCopyOfAnotherSet($entry)) {
            return $this->refused('working_copy_elsewhere');
        }

        if ($actor->cannot('publish', Article::class) || $actor->cannot('update', $article)) {
            return $this->refused('forbidden');
        }

        $translations = $this->articleInputs($article);

        if ($translations === []) {
            return $this->refused('empty');
        }

        $this->updateArticle->handle(
            $article,
            $actor,
            $article->cover_media_id,
            $translations,
            array_keys($translations),
            $this->version($article),
        );

        return ['outcome' => 'published'];
    }

    /**
     * Whether another set recorded the subject of the entry as a working copy.
     */
    private function isWorkingCopyOfAnotherSet(ChangeEntry $entry): bool
    {
        return ChangeEntry::query()
            ->where('change_set_id', '!=', $entry->change_set_id)
            ->where('subject_type', $entry->subject_type)
            ->where('subject_id', $entry->subject_id)
            ->where('operation', ChangeOperation::Create->value)
            ->get()
            ->contains(fn (ChangeEntry $other): bool => is_numeric($other->after['_working_copy_of'] ?? null));
    }

    /**
     * Write the content of the working copy on the live record. The address
     * and the publication state of the live record stay as they are: the
     * content snapshot holds neither slugs nor statuses. The state of the
     * live record before the publish is recorded in the set, so the publish
     * can be undone like any other step.
     *
     * @return array{outcome: string, fields?: list<string>, reason?: string}
     */
    private function publishWorkingCopy(ChangeEntry $entry, ChangeSet $set, User $actor, Page|Article $copy, Page|Article $original): array
    {
        if ($copy->trashed() || $original->trashed()) {
            return $this->refused('missing');
        }

        if ($actor->cannot('publish', $original::class) || $actor->cannot('update', $original)) {
            return $this->refused('forbidden');
        }

        $stored = $entry->after['_original'] ?? null;

        if (! is_array($stored)) {
            return $this->refused('missing');
        }

        // A person saving the live record between the comparison and the
        // apply must not be overwritten: the record stays locked until the
        // transaction ends.
        $original = $this->locked($original);

        $fields = array_values(array_diff(
            ApplySnapshot::changedFields($stored, $this->recorder->snapshot($original)),
            ['_visibility'],
        ));

        // The person changed the live record after the copy was made: the
        // publish would overwrite what they wrote. The copy stays a draft.
        if ($fields !== []) {
            return ['outcome' => 'conflict', 'fields' => $fields];
        }

        $content = $this->recorder->snapshot($copy);

        $this->recorder->update($set, $original, function () use ($original, $content, $actor): Page|Article {
            $current = $original->fresh() ?? $original;

            // The replaced content stays in the history of the record, as
            // when a version is restored.
            $this->snapshots->record($current, $actor->id);

            $this->apply->handle($current, $content, $actor);

            return $current;
        }, bypassLimit: true);

        $copy instanceof Page
            ? $this->deletePage->handle($copy->fresh() ?? $copy, $actor)
            : $this->deleteArticle->handle($copy->fresh() ?? $copy, $actor);

        return ['outcome' => 'published'];
    }

    /**
     * The live record and its translations, locked for the rest of the
     * transaction.
     */
    private function locked(Page|Article $original): Page|Article
    {
        $locked = $original::withTrashed()->whereKey($original->getKey())->lockForUpdate()->first() ?? $original;

        $scope = $locked instanceof Page ? PageTranslation::LIVE_PARENT_SCOPE : ArticleTranslation::LIVE_PARENT_SCOPE;

        $locked->translations()->withoutGlobalScope($scope)->lockForUpdate()->get();

        return $locked;
    }

    /**
     * @return array{outcome: string, reason?: string}
     */
    private function publishService(ChangeEntry $entry, User $actor): array
    {
        $service = Service::query()->whereKey($entry->subject_id)->first();

        if ($service === null) {
            return $this->refused('missing');
        }

        if ($actor->cannot('update', $service)) {
            return $this->refused('forbidden');
        }

        $this->updateService->handle($service, ['published' => true], $this->version($service), null, $actor);

        return ['outcome' => 'published'];
    }

    /**
     * @return array{outcome: string, reason?: string}
     */
    private function publishFaq(ChangeEntry $entry, User $actor): array
    {
        $faq = Faq::query()->whereKey($entry->subject_id)->first();

        if ($faq === null) {
            return $this->refused('missing');
        }

        if ($actor->cannot('update', $faq)) {
            return $this->refused('forbidden');
        }

        $this->updateFaq->handle($faq, ['published' => true], $this->version($faq), $actor);

        return ['outcome' => 'published'];
    }

    /**
     * @return array{outcome: string, reason?: string}
     */
    private function publishHomeSection(ChangeEntry $entry, User $actor): array
    {
        $section = HomeSection::query()->whereKey($entry->subject_id)->first();

        if ($section === null) {
            return $this->refused('missing');
        }

        if ($actor->cannot('update', $section)) {
            return $this->refused('forbidden');
        }

        $this->toggleHomeSection->handle($section, $actor, true);

        return ['outcome' => 'published'];
    }

    /**
     * @param  array<string, list<int>>  $blocked
     * @return array{outcome: string, reason?: string}
     */
    private function publishMenuItem(ChangeEntry $entry, User $actor, array $blocked): array
    {
        $item = MenuItem::query()->whereKey($entry->subject_id)->first();

        if ($item === null) {
            return $this->refused('missing');
        }

        if ($actor->cannot('update', $item)) {
            return $this->refused('forbidden');
        }

        $target = $item->page_id ?? $item->article_id;
        $type = $item->page_id !== null ? (new Page)->getMorphClass() : (new Article)->getMorphClass();

        // An item never points visitors at a record that is not visible.
        if ($target !== null && (in_array($target, $blocked[$type] ?? [], true) || ! $this->targetIsVisible($item))) {
            return $this->refused('target_unpublished');
        }

        if ($item->hidden) {
            // No action owns the flag; the observer of the model drops the
            // cached public menus after the transaction commits.
            $item->forceFill(['hidden' => false])->save();
        }

        return ['outcome' => 'published'];
    }

    private function targetIsVisible(MenuItem $item): bool
    {
        if ($item->page_id !== null) {
            return PageTranslation::query()
                ->where('page_id', $item->page_id)
                ->where('status', PublicationStatus::Published->value)
                ->exists();
        }

        if ($item->article_id !== null) {
            return ArticleTranslation::query()
                ->where('article_id', $item->article_id)
                ->where('status', PublicationStatus::Published->value)
                ->exists();
        }

        return true;
    }

    /**
     * The stored translations of a page, every one of them to be published.
     *
     * @return array<string, PageTranslationInputData>
     */
    private function pageInputs(Page $page): array
    {
        $inputs = [];

        foreach ($page->translations()->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)->orderBy('locale')->get() as $translation) {
            $inputs[$translation->locale] = new PageTranslationInputData(
                title: $translation->title,
                slug: $translation->slug,
                metaDescription: $translation->meta_description,
                body: $translation->body,
                bodyMarkdown: $translation->body_markdown,
                status: PublicationStatus::Published,
                seoTitle: $translation->seo_title,
                focusKeyword: $translation->focus_keyword,
                noindex: $translation->noindex,
                ogImageMediaId: $translation->og_image_media_id,
            );
        }

        return $inputs;
    }

    /**
     * @return array<string, ArticleTranslationInputData>
     */
    private function articleInputs(Article $article): array
    {
        $inputs = [];

        foreach ($article->translations()->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)->orderBy('locale')->get() as $translation) {
            $inputs[$translation->locale] = new ArticleTranslationInputData(
                title: $translation->title,
                slug: $translation->slug,
                excerpt: $translation->excerpt,
                metaDescription: $translation->meta_description,
                body: $translation->body,
                bodyMarkdown: $translation->body_markdown,
                status: PublicationStatus::Published,
                publishedOn: null,
                seoTitle: $translation->seo_title,
                focusKeyword: $translation->focus_keyword,
                noindex: $translation->noindex,
                ogImageMediaId: $translation->og_image_media_id,
            );
        }

        return $inputs;
    }

    private function version(Page|Article|Service|Faq $record): string
    {
        return $record->updated_at?->toIso8601String() ?? '';
    }

    /**
     * @return array{outcome: string, reason: string}
     */
    private function refused(string $reason): array
    {
        return ['outcome' => 'refused', 'reason' => $reason];
    }

    /**
     * The first message of a refused publish (a taken slug, a missing
     * target, a broken menu structure).
     */
    private function reason(ValidationException $exception): string
    {
        $message = Arr::first(Arr::flatten($exception->errors()));

        return is_string($message) && $message !== '' ? $message : 'invalid';
    }
}
