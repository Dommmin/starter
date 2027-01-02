<?php

namespace App\Actions\Home;

use App\Data\Content\ArticleSummaryData;
use App\Data\Content\PublicServiceSummaryData;
use App\Data\Home\ContactContentData;
use App\Data\Home\CtaContentData;
use App\Data\Home\FaqContentData;
use App\Data\Home\FeaturesContentData;
use App\Data\Home\HeroContentData;
use App\Data\Home\HomeActionData;
use App\Data\Home\HomeCtaData;
use App\Data\Home\HomeFaqData;
use App\Data\Home\HomeFaqItemData;
use App\Data\Home\HomeHeroData;
use App\Data\Home\HomeLatestArticlesData;
use App\Data\Home\HomeLinkData;
use App\Data\Home\HomePortfolioData;
use App\Data\Home\HomePortfolioItemData;
use App\Data\Home\HomePricingData;
use App\Data\Home\HomePricingPlanData;
use App\Data\Home\HomeSectionData;
use App\Data\Home\HomeServicesData;
use App\Data\Home\HomeSwitcherData;
use App\Data\Home\HomeSwitcherItemData;
use App\Data\Home\HomeTeamData;
use App\Data\Home\HomeTeamMemberData;
use App\Data\Home\LatestArticlesContentData;
use App\Data\Home\PortfolioContentData;
use App\Data\Home\PricingContentData;
use App\Data\Home\ServicesContentData;
use App\Data\Home\SwitcherContentData;
use App\Data\Home\TeamContentData;
use App\Data\Home\TestimonialsContentData;
use App\Data\Media\MediaImageData;
use App\Enums\HomeLinkTarget;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\Service;
use App\Models\User;
use App\Repositories\Content\ArticleRepository;
use App\Repositories\Content\PageRepository;
use App\Repositories\Content\ServiceRepository;
use App\Repositories\Home\HomeSectionRepository;
use App\Repositories\Media\MediaAssetRepository;
use App\Services\Home\HomeLinkResolver;
use App\Services\Localization\LocalizationConfig;
use App\Services\Localization\LocalizedUrlGenerator;
use App\Services\Seo\ArticleOgImage;
use Illuminate\Database\Eloquent\Collection;
use LogicException;

/**
 * Build the enabled sections of the public home page in a locale: display
 * order, action URLs resolved for the locale, FAQ questions, the newest
 * articles and DAM images loaded. No enabled section means an empty list; a
 * services section without a published service and a switcher without views are
 * left out.
 */
class BuildHomeSections
{
    public function __construct(
        private readonly HomeSectionRepository $sections,
        private readonly ArticleRepository $articles,
        private readonly ServiceRepository $services,
        private readonly PageRepository $pages,
        private readonly HomeLinkResolver $links,
        private readonly LocalizedUrlGenerator $urls,
        private readonly MediaAssetRepository $media,
        private readonly ArticleOgImage $ogImages,
        private readonly LocalizationConfig $config,
    ) {}

    /**
     * @param  User|null  $viewer  Signed-in user; guest-only actions are replaced or dropped for them.
     * @return list<HomeSectionData>
     */
    public function handle(string $locale, ?User $viewer = null): array
    {
        return $this->buildFromCollection($this->sections->enabledFor($locale), $locale, $viewer);
    }

    /**
     * @param  Collection<int, HomeSection>|Collection<int, PageSection>  $sections
     * @return list<HomeSectionData>
     */
    public function buildFromCollection(Collection $sections, string $locale, ?User $viewer = null): array
    {
        $items = array_values(array_filter(
            $sections->all(),
            static fn (HomeSection|PageSection $section): bool => $section->type->isAvailable(),
        ));
        $publishedPages = $this->pages->publishedInLocale($locale, $this->linkedPageIds($items));
        $images = $this->media->usableImagesByIds($this->imageIds($items));

        $result = [];
        foreach ($items as $section) {
            $content = $this->content($section, $locale, $publishedPages, $images, $viewer);
            if (($content instanceof HomeServicesData || $content instanceof HomeSwitcherData) && $content->items === []) {
                continue;
            }

            $result[] = new HomeSectionData(
                id: $section->id,
                type: $section->type,
                anchor: $section->type->anchor(),
                content: $content,
            );
        }

        return $result;
    }

    /**
     * @param  array<int, PageTranslation>  $publishedPages
     * @param  Collection<int, MediaAsset>  $images
     */
    private function content(HomeSection|PageSection $section, string $locale, array $publishedPages, Collection $images, ?User $viewer): HomeHeroData|FeaturesContentData|HomeFaqData|TestimonialsContentData|HomeLatestArticlesData|ContactContentData|HomeCtaData|HomePortfolioData|HomeTeamData|HomePricingData|HomeServicesData|HomeSwitcherData
    {
        $content = $section->content;
        $serviceUrls = $content instanceof PricingContentData ? $this->serviceUrls($content, $locale) : [];

        return match (true) {
            $content instanceof HeroContentData => new HomeHeroData(
                eyebrow: $content->eyebrow,
                title: $content->title,
                description: $content->description,
                primaryAction: $this->links->resolve($content->primaryAction, $locale, $publishedPages, $viewer),
                secondaryAction: $this->links->resolve($content->secondaryAction, $locale, $publishedPages, $viewer),
                image: $this->image($content->imageId, $images),
                imageAlt: $this->imageAlt($content->imageId, $images),
                stats: $content->stats,
                variant: $content->variant,
            ),
            $content instanceof CtaContentData => new HomeCtaData(
                title: $content->title,
                description: $content->description,
                primaryAction: $this->links->resolve($content->primaryAction, $locale, $publishedPages, $viewer),
                secondaryAction: $this->links->resolve($content->secondaryAction, $locale, $publishedPages, $viewer),
            ),
            $content instanceof FaqContentData => new HomeFaqData(
                title: $content->title,
                description: $content->description,
                items: array_values($this->sections->publishedFaqs($locale, $content->limit)
                    ->map(fn ($faq) => HomeFaqItemData::fromModel($faq))
                    ->all()),
            ),
            $content instanceof LatestArticlesContentData => new HomeLatestArticlesData(
                title: $content->title,
                items: $this->latestArticles($locale, $content->limit),
                listUrl: $this->urls->url('articles.index', [], $locale),
            ),
            $content instanceof PortfolioContentData => new HomePortfolioData(
                title: $content->title,
                description: $content->description,
                items: [
                    ...$this->projectTiles($content->projectIds, $locale),
                    ...array_map(fn ($item): HomePortfolioItemData => new HomePortfolioItemData(
                        title: $item->title,
                        category: $item->category,
                        description: $item->description,
                        image: $this->image($item->imageId, $images),
                        imageAlt: $this->imageAlt($item->imageId, $images),
                        url: $item->url,
                    ), $content->items),
                ],
            ),
            $content instanceof TeamContentData => new HomeTeamData(
                title: $content->title,
                description: $content->description,
                items: array_map(fn ($member): HomeTeamMemberData => new HomeTeamMemberData(
                    name: $member->name,
                    role: $member->role,
                    bio: $member->bio,
                    photo: $this->image($member->photoId, $images),
                    photoAlt: $this->imageAlt($member->photoId, $images),
                    skills: $member->skills,
                ), $content->items),
            ),
            $content instanceof PricingContentData => new HomePricingData(
                title: $content->title,
                description: $content->description,
                items: array_map(fn ($plan): HomePricingPlanData => new HomePricingPlanData(
                    name: $plan->name,
                    priceMinor: $plan->priceMinor,
                    currency: $plan->currency,
                    priceFrom: $plan->priceFrom,
                    period: $plan->period,
                    description: $plan->description,
                    features: $plan->features,
                    highlighted: $plan->highlighted,
                    action: $this->pricingAction(
                        $this->links->resolve($plan->action, $locale, $publishedPages, $viewer),
                        $plan->action?->target === HomeLinkTarget::Page ? ($serviceUrls[$plan->serviceId]['key'] ?? null) : null,
                    ),
                    serviceUrl: $serviceUrls[$plan->serviceId]['url'] ?? null,
                ), $content->items),
                note: $content->note,
                layout: $content->layout,
            ),
            $content instanceof ServicesContentData => new HomeServicesData(
                items: $this->serviceCards($locale, $content->limit),
                title: $content->title,
                description: $content->description,
                listUrl: $this->urls->url('services.index', [], $locale),
            ),
            $content instanceof SwitcherContentData => new HomeSwitcherData(
                title: $content->title,
                description: $content->description,
                items: array_map(fn ($view): HomeSwitcherItemData => new HomeSwitcherItemData(
                    label: $view->label,
                    title: $view->title,
                    text: $view->text,
                    image: $this->image($view->imageId, $images),
                    imageAlt: $this->imageAlt($view->imageId, $images),
                    action: $this->links->resolve($view->action, $locale, $publishedPages, $viewer),
                ), $content->items),
            ),
            $content instanceof FeaturesContentData,
            $content instanceof TestimonialsContentData,
            $content instanceof ContactContentData => $content,
            default => throw new LogicException("Unsupported content of home section [{$section->id}]."),
        };
    }

    /**
     * Tiles of the selected catalog projects, in the saved order. A project
     * that is unpublished, deleted or has no version in the language is left out.
     *
     * @param  array<int, mixed>  $ids
     * @return list<HomePortfolioItemData>
     */
    private function projectTiles(array $ids, string $locale): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        if ($ids === []) {
            return [];
        }

        $isDefault = $locale === $this->config->getPublicDefault();
        $projects = Project::query()
            ->whereKey($ids)
            ->where('published', true)
            ->with('cover', 'translations')
            ->get()
            ->keyBy('id');

        $tiles = [];
        foreach ($ids as $id) {
            $project = $projects->get($id);
            if ($project === null) {
                continue;
            }

            $version = $isDefault ? $project : $project->translations->firstWhere('locale', $locale);
            if ($version === null) {
                continue;
            }

            $tiles[] = new HomePortfolioItemData(
                title: $version->name,
                category: null,
                description: $version->problem,
                image: $project->cover === null ? null : MediaImageData::fromAsset($project->cover),
                imageAlt: $project->cover->alt ?? '',
                url: $this->urls->url('projects.show', ['slug' => $version->slug], $locale),
                external: false,
            );
        }

        return $tiles;
    }

    /**
     * Cards of the published services of the locale in catalog order.
     *
     * @return list<PublicServiceSummaryData>
     */
    private function serviceCards(string $locale, ?int $limit): array
    {
        $query = $this->services->published($locale);
        if ($limit !== null) {
            $query->limit($limit);
        }

        $cards = [];
        foreach ($query->get() as $record) {
            $cards[] = PublicServiceSummaryData::fromRecord($record, $this->urls->url('services.show', ['slug' => $record->slug], $locale));
        }

        return $cards;
    }

    private function pricingAction(?HomeLinkData $action, ?string $serviceKey): ?HomeLinkData
    {
        if ($action === null || $serviceKey === null || str_contains($action->url, '#')) {
            return $action;
        }

        // A fragment keeps the selection out of the request and referrer.
        return new HomeLinkData($action->label, $action->url.'#service='.rawurlencode($serviceKey));
    }

    /**
     * Pages of the services a price list links to, by service id. A service
     * that is unpublished or has no version in the language is left out.
     *
     * @return array<int, array{url: string, key: string}>
     */
    private function serviceUrls(PricingContentData $content, string $locale): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($plan): ?int => $plan->serviceId, $content->items))));
        if ($ids === []) {
            return [];
        }

        $isDefault = $locale === $this->config->getPublicDefault();
        $services = Service::query()->whereKey($ids)->where('published', true)->with('translations')->get();

        $urls = [];
        foreach ($services as $service) {
            $slug = $isDefault ? $service->slug : $service->translation($locale)?->slug;
            if ($slug !== null) {
                $urls[$service->id] = [
                    'url' => $this->urls->url('services.show', ['slug' => $slug], $locale),
                    'key' => str_replace('-', '_', $service->slug),
                ];
            }
        }

        return $urls;
    }

    /**
     * @return list<ArticleSummaryData>
     */
    private function latestArticles(string $locale, int $limit): array
    {
        $items = [];
        foreach ($this->articles->latestPublished($locale, $limit) as $translation) {
            $items[] = ArticleSummaryData::fromTranslation(
                $translation,
                $this->urls->url('articles.show', ['slug' => $translation->slug], $locale),
                drawn: $this->ogImages->picture($translation),
            );
        }

        return $items;
    }

    /**
     * Responsive picture of a referenced DAM image; null when the asset was
     * deleted or is no longer a usable image.
     *
     * @param  Collection<int, MediaAsset>  $images
     */
    private function image(?int $id, Collection $images): ?MediaImageData
    {
        $asset = $id === null ? null : $images->get($id);

        return $asset === null ? null : MediaImageData::fromAsset($asset);
    }

    /**
     * Alternative text of a referenced DAM image (it belongs to the asset).
     *
     * @param  Collection<int, MediaAsset>  $images
     */
    private function imageAlt(?int $id, Collection $images): string
    {
        return ($id === null ? null : $images->get($id))->alt ?? '';
    }

    /**
     * Ids of the DAM images referenced by section content.
     *
     * @param  array<int, HomeSection|PageSection>  $sections
     * @return list<int>
     */
    private function imageIds(array $sections): array
    {
        $ids = [];
        foreach ($sections as $section) {
            $content = $section->content;

            if ($content instanceof HeroContentData && $content->imageId !== null) {
                $ids[] = $content->imageId;
            }

            if ($content instanceof PortfolioContentData) {
                foreach ($content->items as $item) {
                    if ($item->imageId !== null) {
                        $ids[] = $item->imageId;
                    }
                }
            }

            if ($content instanceof SwitcherContentData) {
                foreach ($content->items as $view) {
                    if ($view->imageId !== null) {
                        $ids[] = $view->imageId;
                    }
                }
            }

            if ($content instanceof TeamContentData) {
                foreach ($content->items as $member) {
                    if ($member->photoId !== null) {
                        $ids[] = $member->photoId;
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Ids of the CMS pages referenced by hero, CTA, pricing and switcher actions.
     *
     * @param  array<int, HomeSection|PageSection>  $sections
     * @return list<int>
     */
    private function linkedPageIds(array $sections): array
    {
        $ids = [];
        foreach ($sections as $section) {
            $content = $section->content;

            $actions = match (true) {
                $content instanceof HeroContentData, $content instanceof CtaContentData => [$content->primaryAction, $content->secondaryAction],
                $content instanceof PricingContentData => array_map(fn ($plan): ?HomeActionData => $plan->action, $content->items),
                $content instanceof SwitcherContentData => array_map(fn ($view): ?HomeActionData => $view->action, $content->items),
                default => [],
            };

            foreach ($actions as $action) {
                if ($action instanceof HomeActionData && $action->target === HomeLinkTarget::Page && $action->pageId !== null) {
                    $ids[] = $action->pageId;
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
