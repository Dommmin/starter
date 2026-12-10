<?php

namespace App\Http\Controllers\Content;

use App\Actions\Comments\BuildArticleComments;
use App\Actions\Content\BuildArticleExtras;
use App\Actions\Reactions\BuildReactions;
use App\Data\Content\ArticleSummaryData;
use App\Data\Content\PublicArticleData;
use App\Data\Content\PublicArticleListData;
use App\Data\Content\PublicTagData;
use App\Data\Listing\ListPaginationData;
use App\Enums\ContentFormat;
use App\Enums\Module;
use App\Enums\ReactionTarget;
use App\Http\Controllers\Controller;
use App\Models\ArticleTranslation;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Content\TagRepository;
use App\Repositories\Settings\SiteSettingsRepository;
use App\Services\Content\ContentBodyPayload;
use App\Services\Content\ReadingTime;
use App\Services\Content\RichTextRenderer;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizationManager;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Services\Seo\ArticleOgImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PublicArticleController extends Controller
{
    private const int PER_PAGE = 12;

    public function __construct(
        private readonly ArticleRepository $articles,
        private readonly TagRepository $tags,
        private readonly ContentBodyPayload $body,
        private readonly LocalizationConfig $config,
        private readonly LocalizationManager $localization,
        private readonly LocalizedUrlGenerator $urls,
        private readonly BuildArticleComments $comments,
        private readonly BuildArticleExtras $extras,
        private readonly BuildReactions $reactions,
        private readonly ArticleOgImage $ogImages,
        private readonly ReadingTime $readingTime,
        private readonly SiteSettingsRepository $settings,
        private readonly RichTextRenderer $richText,
    ) {}

    /**
     * List the newest visible articles of the current public locale,
     * optionally filtered by `?tag=`. An unknown tag or a page number beyond
     * the last page is a 404.
     */
    public function index(Request $request): Response
    {
        $locale = $this->localization->getCurrentLocale($request);
        $fallback = $this->config->getPublicFallback();
        $listUrl = $this->urls->url('articles.index', [], $locale);

        $tagSlug = $request->query('tag');
        $tag = null;
        if ($tagSlug !== null) {
            $tag = is_string($tagSlug) ? $this->tags->findBySlug($tagSlug) : null;
            abort_if($tag === null, 404);
        }

        $paginator = $this->articles->publishedPage($locale, self::PER_PAGE, $tag);

        abort_if($paginator->currentPage() > max(1, $paginator->lastPage()), 404);

        $showReadingTime = $this->settings->articleDisplay()['reading_time'];

        $items = [];
        foreach ($paginator->items() as $translation) {
            $items[] = ArticleSummaryData::fromTranslation(
                $translation,
                $this->urls->url('articles.show', ['slug' => $translation->slug], $locale),
                PublicTagData::listOf($translation->article->tags, $locale, $fallback, $listUrl),
                $showReadingTime ? $this->minutes($translation) : null,
                $this->ogImages->picture($translation),
            );
        }

        return Inertia::render('articles/index', new PublicArticleListData(
            items: $items,
            pagination: new ListPaginationData(
                page: $paginator->currentPage(),
                totalPages: $paginator->lastPage(),
                total: $paginator->total(),
                perPage: $paginator->perPage(),
            ),
            locale: $locale,
            listUrl: $listUrl,
            tags: PublicTagData::listOf($this->tags->withPublishedArticles($locale), $locale, $fallback, $listUrl),
            activeTag: $tag === null ? null : PublicTagData::fromTag($tag, $locale, $fallback, $listUrl),
        ));
    }

    /**
     * Show a visible article translation in the current public locale. A
     * former slug of a visible translation answers with a single 301 to its
     * current URL. Drafts, scheduled and missing translations and unknown
     * slugs are indistinguishable 404s.
     */
    public function show(Request $request): Response|RedirectResponse
    {
        $locale = $this->localization->getCurrentLocale($request);
        $slug = (string) $request->route('slug');

        $translation = $this->articles->findPublishedTranslation($locale, $slug);

        if ($translation === null) {
            $target = $this->articles->findPublishedRedirectTarget($locale, $slug);

            abort_if($target === null, 404);

            return redirect()->to(
                $this->urls->url('articles.show', ['slug' => $target->slug], $target->locale),
                301,
            );
        }

        $alternates = [];
        $hidden = [];
        foreach ($this->config->getPublicLocales() as $alternateLocale) {
            $alternate = $translation->article->translation($alternateLocale);

            if ($alternate !== null) {
                $alternates[$alternateLocale] = $this->urls->url('articles.show', ['slug' => $alternate->slug], $alternateLocale);

                if ($alternate->noindex) {
                    $hidden[] = $alternateLocale;
                }
            }
        }

        $default = $this->config->getPublicDefault();
        if (isset($alternates[$default])) {
            $alternates['x-default'] = $alternates[$default];
        }

        Inertia::share('i18n.alternateUrls', $alternates);

        // The language switcher offers every version; search engines are
        // only pointed at the ones they may index.
        $indexable = array_diff_key($alternates, array_flip($hidden));
        if (in_array($default, $hidden, true)) {
            unset($indexable['x-default']);
        }

        $listUrl = $this->urls->url('articles.index', [], $locale);

        $body = $this->body->forTranslation($translation);

        $comments = Module::Comments->isEnabled()
            ? $this->comments->handle($translation, $request->user(), $request->integer('comments', 1))
            : null;

        $reactions = Module::Reactions->isEnabled()
            ? $this->reactions->handle(
                ReactionTarget::Article,
                [$translation->article_id => ['reactions.article', ['slug' => $translation->slug]]],
                $request->user(),
                $locale,
            )[$translation->article_id]
            : null;

        return Inertia::render('articles/show', PublicArticleData::fromTranslation(
            $translation,
            $body['bodyHtml'],
            $body['bodyMarkdown'],
            $body['bodyMedia'],
            $body['summary'],
            $listUrl,
            $indexable,
            tags: PublicTagData::listOf($translation->article->tags, $locale, $this->config->getPublicFallback(), $listUrl),
            comments: $comments,
            reactions: $reactions,
            extras: $this->extras->handle($translation, $body['bodyHtml'], $body['bodyMarkdown']),
            generatedImage: $this->ogImages->url($translation),
        ));
    }

    /** The body without the media lookup the article page needs. */
    private function minutes(ArticleTranslation $translation): int
    {
        return $translation->contentFormat() === ContentFormat::Tiptap
            ? $this->readingTime->minutes($this->richText->toHtml($translation->body), null)
            : $this->readingTime->minutes(null, $translation->body_markdown);
    }
}
