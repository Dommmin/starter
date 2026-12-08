<?php

namespace App\Http\Controllers\Admin\ArticleSeries;

use App\Actions\ArticleSeries\SaveArticleSeries;
use App\Actions\Audit\ShareRecordHistory;
use App\Data\Admin\ArticleSeries\ArticleSeriesEditorData;
use App\Data\Admin\ArticleSeries\ArticleSeriesFormData;
use App\Data\Admin\ArticleSeries\ArticleSeriesIndexData;
use App\Data\Admin\ArticleSeries\ArticleSeriesListItemData;
use App\Data\Content\ContentLocalesData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ArticleSeries\SaveArticleSeriesRequest;
use App\Models\ArticleSeries;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of article series (`can` middleware with ArticleSeriesPolicy on
 * every route, re-checked by the save request).
 */
class ArticleSeriesController extends Controller
{
    public function __construct(private readonly LocalizationConfig $localization) {}

    public function index(Request $request): Response
    {
        $locale = app()->getLocale();
        $fallback = $this->localization->getPublicFallback();

        return Inertia::render('admin/article-series/index', new ArticleSeriesIndexData(
            items: array_values(ArticleSeries::query()->withCount('articles')->orderByDesc('id')->get()->map(
                fn (ArticleSeries $series): ArticleSeriesListItemData => ArticleSeriesListItemData::fromModel($series, $locale, $fallback),
            )->all()),
            canCreate: $request->user()?->can('create', ArticleSeries::class) ?? false,
        ));
    }

    public function create(): Response
    {
        return Inertia::render('admin/article-series/create', $this->editor(
            ArticleSeriesFormData::blank($this->localization->getPublicLocales()),
            canDelete: false,
        ));
    }

    public function store(SaveArticleSeriesRequest $request, SaveArticleSeries $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $series = $save->handle(null, $request->seriesName(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleSeries.created')]);

        return to_route('admin.article-series.edit', $series);
    }

    public function edit(Request $request, ArticleSeries $series, ShareRecordHistory $recordHistory): Response
    {
        $recordHistory->handle($request->user(), $series);

        return Inertia::render('admin/article-series/edit', $this->editor(
            ArticleSeriesFormData::fromModel($series, $this->localization->getPublicLocales()),
            canDelete: $request->user()?->can('delete', $series) ?? false,
            canUpdate: $request->user()?->can('update', $series) ?? false,
        ));
    }

    public function update(SaveArticleSeriesRequest $request, ArticleSeries $series, SaveArticleSeries $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->handle($series, $request->seriesName(), $user, $request->expectedUpdatedAt());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleSeries.updated')]);

        return to_route('admin.article-series.edit', $series);
    }

    public function destroy(Request $request, ArticleSeries $series, SaveArticleSeries $save): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $save->delete($series, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articleSeries.deleted')]);

        return to_route('admin.article-series.index');
    }

    private function editor(ArticleSeriesFormData $series, bool $canDelete, bool $canUpdate = true): ArticleSeriesEditorData
    {
        return new ArticleSeriesEditorData(
            series: $series,
            locales: ContentLocalesData::fromConfig($this->localization),
            canDelete: $canDelete,
            canUpdate: $canUpdate,
        );
    }
}
