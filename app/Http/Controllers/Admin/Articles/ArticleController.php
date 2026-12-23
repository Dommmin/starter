<?php

namespace App\Http\Controllers\Admin\Articles;

use App\Actions\Audit\ShareRecordHistory;
use App\Actions\Content\CreateArticle;
use App\Actions\Content\DeleteArticle;
use App\Actions\Content\DuplicateArticle;
use App\Actions\Content\ShareContentPreviewLinks;
use App\Actions\Content\ShareContentRevisions;
use App\Actions\Content\UpdateArticle;
use App\Data\Admin\Articles\ArticleAbilitiesData;
use App\Data\Admin\Articles\ArticleEditorData;
use App\Data\Admin\Articles\ArticleFormData;
use App\Data\Admin\Articles\ArticleIndexData;
use App\Data\Admin\Articles\ArticleListFiltersData;
use App\Data\Admin\Articles\ArticleListItemData;
use App\Data\Content\ContentLocalesData;
use App\Data\Listing\ListPaginationData;
use App\Data\Listing\RecordOptionData;
use App\Enums\AssistantFeature;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Articles\ArticleInputRules;
use App\Http\Requests\Admin\Articles\ListArticlesRequest;
use App\Http\Requests\Admin\Articles\StoreArticleRequest;
use App\Http\Requests\Admin\Articles\UpdateArticleRequest;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\NewsletterSubscriber;
use App\Models\Tag;
use App\Models\User;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Content\ContentPreviewLinks;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin CRUD of articles. Authorization: `can` middleware on every route
 * (ArticlePolicy) plus the publish check in the store/update requests.
 */
class ArticleController extends Controller
{
    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly ContentPreviewLinks $previewLinks,
        private readonly LocalizationConfig $localization,
        private readonly SiteSettingsRepository $settings,
    ) {}

    /**
     * Display the searchable, filterable, paginated article list.
     */
    public function index(ListArticlesRequest $request): Response
    {
        $listQuery = $request->listQuery();
        $validated = $request->validated();
        $filters = $listQuery->filtersPayload($validated);
        $defaultLocale = $this->localization->getPublicDefault();

        $paginator = $listQuery->paginate($this->articles->adminListQuery(), $validated);

        $items = [];
        foreach ($paginator->items() as $article) {
            $items[] = ArticleListItemData::fromArticle($article, $filters['locale'], $defaultLocale);
        }

        return Inertia::render('admin/articles/index', new ArticleIndexData(
            items: $items,
            pagination: ListPaginationData::from($listQuery->paginationPayload($paginator)),
            filters: ArticleListFiltersData::from($filters),
            locales: ContentLocalesData::fromConfig($this->localization),
            can: $this->abilities($request, null),
        ));
    }

    /**
     * Every series, named in the panel locale; for a reader of the article
     * only the one it belongs to.
     *
     * @return list<RecordOptionData>
     */
    private function seriesOptions(?User $user = null, ?Article $article = null): array
    {
        $readOnly = $article !== null && ! ($user?->can('updateContent', $article) ?? false);
        $fallback = $this->localization->getPublicDefault();

        return array_values(ArticleSeries::query()
            ->when($readOnly, fn (Builder $query): Builder => $query->whereKey($article?->series_id))
            ->orderBy('id')
            ->get()
            ->map(fn (ArticleSeries $series): RecordOptionData => new RecordOptionData(
                id: $series->id,
                label: $series->nameIn(app()->getLocale(), $fallback),
            ))
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->all());
    }

    /**
     * Show the form for a new article.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('admin/articles/create', new ArticleEditorData(
            article: ArticleFormData::blank($this->localization->getPublicLocales()),
            locales: ContentLocalesData::fromConfig($this->localization),
            can: $this->abilities($request, null, creating: true),
            tagOptions: $this->tagOptions($request->user(), null),
            seriesOptions: $this->seriesOptions(),
            maxTags: ArticleInputRules::MAX_TAGS,
            trashDays: (int) config('content.trash_days'),
            defaultContentFormat: $this->settings->defaultContentFormat(),
        ));
    }

    /**
     * Store a new article with its cover and translations.
     */
    public function store(StoreArticleRequest $request, CreateArticle $createArticle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $article = $createArticle->handle($user, $request->coverMediaId(), $request->translations(), $request->tagIds(), $request->commentsEnabled(), $request->series());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articles.created')]);

        return to_route('admin.articles.edit', $article);
    }

    /**
     * Show the form for editing the article.
     */
    public function edit(Request $request, Article $article, ShareRecordHistory $recordHistory, ShareContentRevisions $revisions, ShareContentPreviewLinks $shareLinks): Response
    {
        $recordHistory->handle($request->user(), $article);
        $revisions->handle($request->user(), $article);
        $shareLinks->handle($request->user(), $article);

        $article = $this->articles->forEditor($article);

        if ($request->user()?->can('send', NewsletterSubscriber::class)) {
            Inertia::share('newsletterSend', $article->translations
                ->filter(fn (ArticleTranslation $translation): bool => $translation->isPublished() && $translation->published_at?->isPast() === true)
                ->map(fn (ArticleTranslation $translation): array => [
                    'locale' => $translation->locale,
                    'sentAt' => $translation->newsletter_sent_at?->toIso8601String(),
                ])
                ->values()
                ->all());
        }

        return Inertia::render('admin/articles/edit', new ArticleEditorData(
            article: ArticleFormData::fromArticle($article, $this->localization->getPublicLocales()),
            locales: ContentLocalesData::fromConfig($this->localization),
            can: $this->abilities($request, $article),
            previewUrls: $this->previewLinks->forArticle($article, $this->localization->getPublicLocales()),
            tagOptions: $this->tagOptions($request->user(), $article),
            seriesOptions: $this->seriesOptions($request->user(), $article),
            maxTags: ArticleInputRules::MAX_TAGS,
            trashDays: (int) config('content.trash_days'),
            defaultContentFormat: $this->settings->defaultContentFormat(),
        ));
    }

    /**
     * Update the article; a stale `updated_at` yields a `conflict` error.
     */
    public function update(UpdateArticleRequest $request, Article $article, UpdateArticle $updateArticle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $updateArticle->handle(
            $article,
            $user,
            $request->coverMediaId(),
            $request->translations(),
            $this->localization->getPublicLocales(),
            $request->expectedUpdatedAt(),
            $request->tagIds(),
            $request->commentsEnabled(),
            $request->series(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articles.updated')]);

        return to_route('admin.articles.edit', $article);
    }

    /**
     * Copy the article with its cover, tags and translations as a new draft
     * article and open the copy's editor.
     */
    public function duplicate(Request $request, Article $article, DuplicateArticle $duplicateArticle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $copy = $duplicateArticle->handle($article, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articles.duplicated')]);

        return to_route('admin.articles.edit', $copy);
    }

    /**
     * Permanently delete the article with all translations (administrators only).
     */
    public function destroy(Request $request, Article $article, DeleteArticle $deleteArticle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $deleteArticle->handle($article, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('admin.articles.deleted')]);

        return to_route('admin.articles.index');
    }

    /**
     * @return list<RecordOptionData>
     */
    private function tagOptions(?User $user, ?Article $article): array
    {
        $offered = OfferedTargets::tags(
            $user,
            $article === null ? [] : array_values($article->tags->modelKeys()),
            $article === null || ($user?->can('updateContent', $article) ?? false),
        );
        $locale = app()->getLocale();
        $fallback = $this->localization->getPublicFallback();

        return array_values($offered->query()->orderBy('slug')->get()->map(
            fn (Tag $tag): RecordOptionData => new RecordOptionData($tag->id, $tag->nameIn($locale, $fallback)),
        )->all());
    }

    /**
     * Without a record `update` answers for the list, or with `$creating` for
     * the create form, which stays editable for whoever may create.
     */
    private function abilities(Request $request, ?Article $article, bool $creating = false): ArticleAbilitiesData
    {
        $user = $request->user();

        return new ArticleAbilitiesData(
            create: $user?->can('create', Article::class) ?? false,
            update: $article !== null
                ? ($user?->can('updateContent', $article) ?? false)
                : ($user?->hasPermission($creating ? Permission::ArticlesCreate : Permission::ArticlesUpdate) ?? false),
            publish: $user?->can('publish', Article::class) ?? false,
            delete: $article !== null
                ? ($user?->can('delete', $article) ?? false)
                : ($user?->hasPermission(Permission::ArticlesDelete) ?? false),
            suggestSeo: AssistantFeature::SeoMeta->isAvailable()
                && ($user?->can('create', Article::class) ?? false),
            suggestTranslation: AssistantFeature::Translation->isAvailable()
                && ($user?->can('create', Article::class) ?? false),
            rewriteText: AssistantFeature::TextRewrite->isAvailable()
                && ($user?->can('create', Article::class) ?? false),
            duplicate: $article !== null
                ? ($user?->can('duplicate', $article) ?? false)
                : ($user?->can('create', Article::class) ?? false),
            publishLocked: $article !== null && ($user?->can('update', $article) ?? false) && ! $user->can('updateContent', $article),
        );
    }
}
