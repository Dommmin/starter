<?php

namespace App\Services\Content;

use App\Data\Admin\Quality\ContentIssueData;
use App\Data\Admin\Quality\ContentQualityData;
use App\Data\Home\PortfolioContentData;
use App\Enums\ContentFormat;
use App\Enums\ContentIssueType;
use App\Enums\HomeSectionType;
use App\Enums\MediaStatus;
use App\Enums\MenuItemType;
use App\Enums\Permission;
use App\Models\ArticleCta;
use App\Models\ArticleTranslation;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\User;
use App\Repositories\Media\MediaAssetRepository;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Support\Str;

/**
 * Problems visitors or search engines would notice. Checks published
 * translations (drafts are unfinished by nature), clean images of the media
 * library and addresses typed by hand into call to action boxes, menus and
 * portfolio projects. Links inside page sections are not checked.
 */
class ContentQualityReport
{
    public const int LIMIT = 200;

    public function __construct(
        private readonly InternalLinkChecker $links,
        private readonly MarkdownText $markdown,
        private readonly MediaAssetRepository $media,
        private readonly LocalizationConfig $localization,
    ) {}

    /**
     * The problems in the sections the viewer may list. The address of the
     * editor is given only when the viewer may open it.
     */
    public function build(User $viewer): ContentQualityData
    {
        /** @var array<string, list<ContentIssueData>> $found */
        $found = [];

        if ($viewer->hasPermission(Permission::PagesViewAny)) {
            $this->translations(PageTranslation::query()->published()->with('page')->lazyById(200), 'admin.pages.edit', 'page_id', $viewer->hasPermission(Permission::PagesView), $found);
        }

        if ($viewer->hasPermission(Permission::ArticlesViewAny)) {
            $opens = $viewer->hasPermission(Permission::ArticlesView);
            $this->translations(ArticleTranslation::query()->published()->lazyById(200), 'admin.articles.edit', 'article_id', $opens, $found);
            $this->callsToAction($opens, $found);
        }

        if ($viewer->hasPermission(Permission::MenuItemsViewAny)) {
            $this->menuItems($viewer->hasPermission(Permission::MenuItemsView), $found);
        }

        if ($viewer->hasPermission(Permission::HomeSectionsViewAny)) {
            $this->portfolioProjects($viewer->hasPermission(Permission::HomeSectionsView), $found);
        }

        if ($viewer->hasPermission(Permission::MediaAssetsViewAny)) {
            $this->images($viewer->hasPermission(Permission::MediaAssetsView), $found);
        }

        $issues = [];
        foreach (ContentIssueType::cases() as $type) {
            array_push($issues, ...($found[$type->value] ?? []));
        }

        return new ContentQualityData(
            issues: array_slice($issues, 0, self::LIMIT),
            total: count($issues),
        );
    }

    /**
     * @param  iterable<int, PageTranslation|ArticleTranslation>  $translations
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function translations(iterable $translations, string $editRoute, string $parentKey, bool $opens, array &$found): void
    {
        $titles = [];

        foreach ($translations as $translation) {
            $editUrl = $opens ? route($editRoute, (int) $translation->getAttribute($parentKey)) : null;
            $add = function (ContentIssueType $type, ?string $detail = null) use (&$found, $translation, $editUrl, $parentKey): void {
                $found[$type->value][] = new ContentIssueData(
                    id: implode(':', [$type->value, $parentKey, $translation->id, md5((string) $detail)]),
                    type: $type,
                    label: $translation->title,
                    locale: $translation->locale,
                    editUrl: $editUrl,
                    detail: $detail,
                );
            };

            if (blank($translation->meta_description) && ! $translation->noindex) {
                $add(ContentIssueType::MissingDescription);
            }

            if ($this->isEmpty($translation)) {
                $add(ContentIssueType::EmptyContent);
            }

            foreach (array_unique($this->hrefs($translation)) as $href) {
                if ($this->links->isBroken($href)) {
                    $add(ContentIssueType::BrokenLink, Str::limit($href, 200));
                }
            }

            foreach ($this->missingMedia($translation) as $id) {
                $add(ContentIssueType::MissingMedia, 'media:'.$id);
            }

            $key = $translation->locale.'|'.Str::lower(trim($translation->title));
            if (isset($titles[$key])) {
                $add(ContentIssueType::DuplicateTitle);
            }
            $titles[$key] = true;
        }
    }

    /**
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function callsToAction(bool $opens, array &$found): void
    {
        $fallback = $this->localization->getPublicDefault();

        foreach (ArticleCta::query()->where('enabled', true)->lazyById(200) as $cta) {
            foreach ($cta->content as $locale => $content) {
                $this->typedAddress(
                    $content['url'],
                    'cta:'.$cta->id.':'.$locale,
                    $content['title'] ?: $cta->titleIn($locale, $fallback),
                    $locale,
                    $opens ? route('admin.article-ctas.edit', $cta) : null,
                    $found,
                );
            }
        }
    }

    /**
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function menuItems(bool $opens, array &$found): void
    {
        foreach (MenuItem::query()->where('type', MenuItemType::External)->lazyById(200) as $item) {
            $this->typedAddress(
                (string) $item->url,
                'menu:'.$item->id,
                $item->label ?: (string) $item->url,
                $item->locale,
                $opens ? route('admin.navigation.edit', $item) : null,
                $found,
            );
        }
    }

    /**
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function portfolioProjects(bool $opens, array &$found): void
    {
        $sections = HomeSection::query()
            ->where('type', HomeSectionType::Portfolio)
            ->where('enabled', true)
            ->lazyById(200);

        foreach ($sections as $section) {
            /** @var PortfolioContentData $content */
            $content = $section->content;

            foreach ($content->items as $index => $project) {
                $this->typedAddress(
                    (string) $project->url,
                    'portfolio:'.$section->id.':'.$index,
                    $project->title,
                    $section->locale,
                    $opens ? route('admin.home-sections.edit', $section) : null,
                    $found,
                );
            }
        }
    }

    /**
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function typedAddress(string $href, string $key, string $label, string $locale, ?string $editUrl, array &$found): void
    {
        if (! $this->links->isBroken($href)) {
            return;
        }

        $found[ContentIssueType::BrokenLink->value][] = new ContentIssueData(
            id: ContentIssueType::BrokenLink->value.':'.$key,
            type: ContentIssueType::BrokenLink,
            label: $label,
            locale: $locale,
            editUrl: $editUrl,
            detail: Str::limit($href, 200),
        );
    }

    private function isEmpty(PageTranslation|ArticleTranslation $translation): bool
    {
        if ($translation instanceof PageTranslation && $translation->page->layout_mode === 'sections') {
            return ! PageSection::query()
                ->where('page_id', $translation->page_id)
                ->where('locale', $translation->locale)
                ->where('enabled', true)
                ->exists();
        }

        if ($translation->contentFormat() === ContentFormat::Markdown) {
            return $this->markdown->summary((string) $translation->body_markdown) === null;
        }

        return RichTextRenderer::summary($translation->body) === null;
    }

    /**
     * Addresses the content links to. Markdown bodies carry their links as
     * markdown, Tiptap bodies as link marks of the document.
     *
     * @return list<string>
     */
    private function hrefs(PageTranslation|ArticleTranslation $translation): array
    {
        if ($translation->contentFormat() === ContentFormat::Markdown) {
            return $this->markdown->links((string) $translation->body_markdown);
        }

        return $this->documentHrefs($translation->body ?? []);
    }

    /**
     * Ids of the images the markdown body references without a clean image
     * in the media library: the reference cannot be rendered.
     *
     * @return list<int>
     */
    private function missingMedia(PageTranslation|ArticleTranslation $translation): array
    {
        if ($translation->contentFormat() !== ContentFormat::Markdown) {
            return [];
        }

        $ids = array_values(array_unique($this->markdown->mediaIds((string) $translation->body_markdown)));

        if ($ids === []) {
            return [];
        }

        $usable = $this->media->usableImagesByIds($ids);

        return array_values(array_filter($ids, fn (int $id): bool => ! $usable->has($id)));
    }

    /**
     * @param  array<array-key, mixed>  $node  Tiptap document or one of its nodes.
     * @return list<string>
     */
    private function documentHrefs(array $node): array
    {
        $found = [];

        foreach ($node as $key => $value) {
            if ($key === 'href' && is_string($value)) {
                $found[] = $value;
            } elseif (is_array($value)) {
                array_push($found, ...$this->documentHrefs($value));
            }
        }

        return $found;
    }

    /**
     * @param  array<string, list<ContentIssueData>>  $found
     */
    private function images(bool $opens, array &$found): void
    {
        $images = MediaAsset::query()
            ->where('status', MediaStatus::Clean)
            ->whereIn('mime', MediaAsset::IMAGE_MIMES)
            ->where(fn ($query) => $query->whereNull('alt')->orWhere('alt', ''))
            ->lazyById(200);

        foreach ($images as $image) {
            $found[ContentIssueType::MissingAltText->value][] = new ContentIssueData(
                id: 'media:'.$image->id,
                type: ContentIssueType::MissingAltText,
                label: $image->original_name,
                locale: null,
                editUrl: $opens ? route('admin.media.edit', $image) : null,
            );
        }
    }
}
