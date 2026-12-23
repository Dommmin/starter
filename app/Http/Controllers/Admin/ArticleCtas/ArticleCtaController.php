<?php

namespace App\Http\Controllers\Admin\ArticleCtas;

use App\Actions\ArticleCtas\SaveArticleCta;
use App\Actions\Audit\ShareRecordHistory;
use App\Data\Admin\ArticleCtas\ArticleCtaEditorData;
use App\Data\Admin\ArticleCtas\ArticleCtaFormData;
use App\Data\Admin\ArticleCtas\ArticleCtaIndexData;
use App\Data\Admin\ArticleCtas\ArticleCtaListItemData;
use App\Data\Content\ContentLocalesData;
use App\Data\Listing\RecordOptionData;
use App\Enums\Module;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleCtas\SaveArticleCtaRequest;
use App\Models\ArticleCta;
use App\Models\LeadMagnet;
use App\Models\Tag;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of call to action boxes (`can` middleware with ArticleCtaPolicy
 * on every route, re-checked by the save request).
 */
class ArticleCtaController extends Controller
{
    public function __construct(private readonly LocalizationConfig $localization) {}

    public function index(Request $request): Response
    {
        $locale = app()->getLocale();
        $fallback = $this->localization->getPublicFallback();

        return Inertia::render('admin/article-ctas/index', new ArticleCtaIndexData(
            items: array_values(ArticleCta::query()->with('tags')->orderBy('sort_order')->orderBy('id')->get()->map(
                fn (ArticleCta $cta): ArticleCtaListItemData => ArticleCtaListItemData::fromModel($cta, $locale, $fallback),
            )->all()),
            canCreate: $request->user()?->can('create', ArticleCta::class) ?? false,
        ));
    }

    public function create(Request $request): Response
    {
        return Inertia::render('admin/article-ctas/create', $this->editor(
            $request->user(),
            ArticleCtaFormData::blank($this->localization->getPublicLocales()),
            canDelete: false,
        ));
    }

    public function store(SaveArticleCtaRequest $request, SaveArticleCta $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cta = $save->handle(null, $request->ctaAttributes(), $request->tagIds(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleCtas.created')]);

        return to_route('admin.article-ctas.edit', $cta);
    }

    public function edit(Request $request, ArticleCta $cta, ShareRecordHistory $recordHistory): Response
    {
        $recordHistory->handle($request->user(), $cta);

        return Inertia::render('admin/article-ctas/edit', $this->editor(
            $request->user(),
            ArticleCtaFormData::fromModel($cta->load('tags'), $this->localization->getPublicLocales()),
            canDelete: $request->user()?->can('delete', $cta) ?? false,
            canUpdate: $request->user()?->can('update', $cta) ?? false,
        ));
    }

    public function update(SaveArticleCtaRequest $request, ArticleCta $cta, SaveArticleCta $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->handle($cta, $request->ctaAttributes(), $request->tagIds(), $user, $request->expectedUpdatedAt());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleCtas.updated')]);

        return to_route('admin.article-ctas.edit', $cta);
    }

    public function destroy(Request $request, ArticleCta $cta, SaveArticleCta $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->delete($cta, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleCtas.deleted')]);

        return to_route('admin.article-ctas.index');
    }

    private function editor(?User $user, ArticleCtaFormData $cta, bool $canDelete, bool $canUpdate = true): ArticleCtaEditorData
    {
        $locale = app()->getLocale();
        $fallback = $this->localization->getPublicFallback();

        return new ArticleCtaEditorData(
            cta: $cta,
            locales: ContentLocalesData::fromConfig($this->localization),
            tagOptions: array_values(OfferedTargets::tags($user, $cta->tagIds, $canUpdate)->query()->orderBy('slug')->get()->map(
                fn (Tag $tag): RecordOptionData => new RecordOptionData(id: $tag->id, label: $tag->nameIn($locale, $fallback)),
            )->all()),
            // Without the module a material box is never shown to readers.
            magnetOptions: Module::LeadMagnets->isEnabled()
                ? array_values(OfferedTargets::leadMagnets(array_filter([$cta->leadMagnetId]), $canUpdate)->query()->orderBy('slug')->get()->map(
                    fn (LeadMagnet $magnet): RecordOptionData => new RecordOptionData(id: $magnet->id, label: $magnet->titleIn($locale)),
                )->all())
                : [],
            canDelete: $canDelete,
            canUpdate: $canUpdate,
        );
    }
}
