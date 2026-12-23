<?php

namespace App\Http\Controllers\Admin\Pages;

use App\Actions\Content\ContentBlocks;
use App\Actions\Home\EnsureHomeSections;
use App\Actions\Home\ListPortfolioProjectOptions;
use App\Actions\Home\ListPricingServiceOptions;
use App\Data\Admin\HomeSections\HomeContactFormOptionData;
use App\Data\Admin\HomeSections\HomePageOptionData;
use App\Data\Admin\HomeSections\HomeSectionAbilitiesData;
use App\Data\Admin\HomeSections\HomeSectionEditorData;
use App\Data\Admin\HomeSections\HomeSectionFormData;
use App\Data\Admin\HomeSections\HomeSectionListItemData;
use App\Data\Admin\Pages\ContentBlockData;
use App\Data\Admin\Pages\PageSectionEditorData;
use App\Data\Admin\Pages\PageSectionsIndexData;
use App\Data\Content\ContentLocaleData;
use App\Data\Content\ContentLocalesData;
use App\Enums\HomeSectionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HomeSections\HomeSectionContentRules;
use App\Http\Requests\Admin\Pages\ReorderPageSectionsRequest;
use App\Http\Requests\Admin\Pages\StorePageSectionRequest;
use App\Models\ContactForm;
use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\PageSection;
use App\Models\User;
use App\Repositories\Content\PageRepository;
use App\Services\Content\ContentSnapshots;
use App\Services\Home\HomeLinkResolver;
use App\Services\Localization\LocalizationConfig;
use App\Support\Content\HomeSectionTargets;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD for reusable sections attached to a content page. The routes
 * check `update` on the page; a write to a published language also needs
 * `publish` (PageSectionPolicy, StorePageSectionRequest,
 * ReorderPageSectionsRequest).
 */
class PageSectionController extends Controller
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly HomeLinkResolver $links,
        private readonly LocalizationConfig $localization,
        private readonly ContentSnapshots $snapshots,
        private readonly ContentBlocks $blocks,
    ) {}

    public function index(Request $request, Page $page): Response
    {
        $locale = $this->resolveLocale($request);
        $page->loadMissing('translations');
        $user = $request->user();
        $canUpdate = $user?->can('updateContent', [$page, $locale]) ?? false;

        $sections = $page->sections()
            ->where('locale', $locale)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $items = array_values(
            $sections
                ->map(static fn (PageSection $section): HomeSectionListItemData => HomeSectionListItemData::fromModel($section))
                ->all(),
        );

        return Inertia::render('admin/pages/sections/index', new PageSectionsIndexData(
            pageId: $page->id,
            pageTitle: $page->translation($locale)->title ?? $page->translation($this->localization->getPublicDefault())->title ?? null,
            locale: $locale,
            locales: ContentLocalesData::fromConfig($this->localization),
            items: $items,
            availableTypes: array_map(static fn (HomeSectionType $type): string => $type->value, HomeSectionType::available()),
            canUpdate: $canUpdate,
            blocks: array_values(ContentBlock::query()
                ->where('locale', $locale)
                ->withCount('sections')
                ->orderBy('name')
                ->orderBy('id')
                ->get()
                ->map(ContentBlockData::fromModel(...))
                ->all()),
            sharedSectionIds: array_values($sections->whereNotNull('content_block_id')->modelKeys()),
            publishLocked: ! $canUpdate && ($user?->can('update', $page) ?? false),
            lockedSectionIds: $canUpdate
                ? array_values($sections
                    ->whereNotNull('content_block_id')
                    ->reject(static fn (PageSection $section): bool => $user->can('update', [$section, $page]))
                    ->modelKeys())
                : [],
        ));
    }

    public function store(StorePageSectionRequest $request, Page $page): RedirectResponse
    {
        $validated = $request->validated();

        /** @var string $locale */
        $locale = $validated['locale'];
        $type = HomeSectionType::from((string) $validated['type']);

        $nextPosition = ((int) $page->sections()->where('locale', $locale)->max('position')) + 1;

        $this->snapshots->record($page, $request->user()?->id);

        $section = $page->sections()->create([
            'locale' => $locale,
            'type' => $type,
            'position' => $nextPosition,
            'enabled' => true,
            'content' => EnsureHomeSections::placeholder($type, $locale),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.pages.sections.created')]);

        return to_route('admin.pages.sections.edit', [$page, $section]);
    }

    public function edit(Request $request, Page $page, PageSection $pageSection, ListPortfolioProjectOptions $projectOptions, ListPricingServiceOptions $serviceOptions): Response
    {
        abort_if($pageSection->page_id !== $page->id, 404);

        $page->loadMissing('translations');

        $user = $request->user();
        $canUpdate = $user?->can('update', [$pageSection, $page]) ?? false;
        $canArrange = $user?->can('arrange', [$pageSection, $page]) ?? false;
        $selected = HomeSectionTargets::selected($pageSection->content);

        $pages = [];
        foreach ($this->pages->publishedInLocale($pageSection->locale, $canUpdate ? null : $selected->pageIds) as $pageId => $translation) {
            $pages[] = new HomePageOptionData(id: $pageId, title: $translation->title);
        }

        $meta = $this->localization->getLocaleMetadata($pageSection->locale);

        $editor = new HomeSectionEditorData(
            section: HomeSectionFormData::fromModel($pageSection),
            locale: new ContentLocaleData(
                code: $pageSection->locale,
                name: $meta['name'] ?? $pageSection->locale,
                native: $meta['native'] ?? $pageSection->locale,
                dir: $meta['dir'] ?? 'ltr',
            ),
            linkTargets: $this->links->availableTargets(),
            pages: $pages,
            can: new HomeSectionAbilitiesData(view: true, update: $canUpdate, reorder: $canUpdate),
            contactForms: array_values(OfferedTargets::contactForms($selected->formKeys, $canUpdate)->query()->orderBy('key')->get()->map(
                fn (ContactForm $form): HomeContactFormOptionData => new HomeContactFormOptionData(
                    key: $form->key,
                    title: $form->titleIn($pageSection->locale, $this->localization->getPublicFallback()),
                ),
            )->all()),
            projects: $pageSection->type === HomeSectionType::Portfolio ? $projectOptions->handle($pageSection->locale, OfferedTargets::projects($request->user(), $selected->projectIds, $canUpdate)) : [],
            services: $pageSection->type === HomeSectionType::Pricing ? $serviceOptions->handle($pageSection->locale, OfferedTargets::services($request->user(), $selected->serviceIds, $canUpdate)) : [],
        );

        return Inertia::render('admin/pages/sections/edit', new PageSectionEditorData(
            pageId: $page->id,
            pageTitle: $page->translation($pageSection->locale)->title ?? $page->translation($this->localization->getPublicDefault())->title ?? null,
            editor: $editor,
            sharedUses: $pageSection->content_block_id === null
                ? null
                : PageSection::query()->where('content_block_id', $pageSection->content_block_id)->count(),
            publishLocked: ! $canArrange && ($user?->can('update', $page) ?? false),
            blockPublishLocked: $canArrange && ! $canUpdate,
        ));
    }

    public function update(Request $request, Page $page, PageSection $pageSection): RedirectResponse
    {
        abort_if($pageSection->page_id !== $page->id, 404);

        $validated = $request->validate([
            'updated_at' => ['required', 'string', 'date'],
            ...app(HomeSectionContentRules::class)->rules($pageSection->type, $pageSection->locale, $request->user(), $pageSection->content),
        ]);

        /** @var array<string, mixed> $contentInput */
        $contentInput = $validated['content'];
        $content = $pageSection->type->contentClass()::from($contentInput);
        $expectedUpdatedAt = (string) $validated['updated_at'];

        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($page, $pageSection, $content, $expectedUpdatedAt, $actor): void {
            $locked = PageSection::query()->whereKey($pageSection->id)->lockForUpdate()->firstOrFail();

            if ($locked->updated_at?->getTimestamp() !== Carbon::parse($expectedUpdatedAt)->getTimestamp()) {
                throw ValidationException::withMessages([
                    'conflict' => __('admin.homeSections.conflict'),
                ]);
            }

            if ($locked->content_block_id !== null) {
                // Records a revision of every page that uses the block.
                $this->blocks->update($locked->content_block_id, $locked->id, $content, $actor);

                return;
            }

            $this->snapshots->record($page, $actor->id);

            $locked->forceFill([
                'content' => $content,
            ])->save();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.homeSections.updated')]);

        return to_route('admin.pages.sections.edit', [$page, $pageSection]);
    }

    public function visibility(Request $request, Page $page, PageSection $pageSection): RedirectResponse
    {
        abort_if($pageSection->page_id !== $page->id, 404);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $this->snapshots->record($page, $request->user()?->id);

        $pageSection->update(['enabled' => (bool) $validated['enabled']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $pageSection->enabled ? __('admin.pages.sections.shown') : __('admin.pages.sections.hidden'),
        ]);

        return back();
    }

    public function reorder(ReorderPageSectionsRequest $request, Page $page): RedirectResponse
    {
        $validated = $request->validated();

        /** @var list<int> $order */
        $order = array_values(array_map('intval', $validated['order']));
        $locale = (string) $validated['locale'];

        $authorId = $request->user()?->id;

        DB::transaction(function () use ($page, $locale, $order, $authorId): void {
            $this->snapshots->record($page, $authorId);

            foreach ($order as $position => $sectionId) {
                $page->sections()
                    ->where('id', $sectionId)
                    ->where('locale', $locale)
                    ->update(['position' => $position + 1]);
            }
        });

        return back();
    }

    public function destroy(Request $request, Page $page, PageSection $pageSection): RedirectResponse
    {
        abort_if($pageSection->page_id !== $page->id, 404);

        $this->snapshots->record($page, $request->user()?->id);

        $pageSection->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.pages.sections.deleted')]);

        return back();
    }

    private function resolveLocale(Request $request): string
    {
        $requested = $request->query('locale');
        $available = $this->localization->getPublicLocales();

        if (is_string($requested) && in_array($requested, $available, true)) {
            return $requested;
        }

        return $this->localization->getPublicDefault();
    }
}
