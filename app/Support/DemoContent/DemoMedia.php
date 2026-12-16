<?php

namespace App\Support\DemoContent;

use App\Actions\Media\DeleteMediaAsset;
use App\Contracts\DemoContent\DemoContentProvider;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Models\ContentBlock;
use App\Models\HomeSection;
use App\Models\MediaAsset;
use App\Models\NewsletterSetting;
use App\Models\PageSection;
use App\Models\PageTranslation;
use App\Models\Project;
use App\Models\ProjectTranslation;
use App\Models\Service;
use App\Models\ServiceTranslation;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Content\MarkdownText;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Sample DAM assets of {@see DemoMediaSeeder}, matched by their fixed UUID.
 * Only the alt text is editable, so an asset counts as edited when its alt
 * text differs from the seeded one (variant generation and the scan also
 * touch `updated_at`). An asset still in use is kept as well, because its
 * references (`nullOnDelete` foreign keys, rich text `mediaId`, markdown
 * `media:<id>`, ids inside section content) would lose it silently. Every
 * record that `--remove-demo` keeps counts, trashed ones included, because
 * they can be restored; unedited sample articles and pages do not, those
 * are removed first. A new place that stores an asset id belongs in
 * {@see self::usedIds()}.
 */
class DemoMedia implements DemoContentProvider
{
    /**
     * Ids of assets referenced by content that stays, computed once per plan.
     *
     * @var array<int, true>|null
     */
    private ?array $usedIds = null;

    public function __construct(
        private readonly DeleteMediaAsset $deleteMediaAsset,
        private readonly DemoArticles $demoArticles,
        private readonly DemoPages $demoPages,
        private readonly MarkdownText $markdown,
    ) {}

    public function label(): string
    {
        return 'media';
    }

    public function resetsInsteadOfDeleting(): bool
    {
        return false;
    }

    public function records(): array
    {
        return array_values(MediaAsset::query()
            ->whereIn('uuid', array_column(DemoMediaSeeder::ASSETS, 'uuid'))
            ->orderBy('id')
            ->get()
            ->all());
    }

    public function isModifiedSinceSeed(Model $record): bool
    {
        $asset = $this->asset($record);

        if (isset($this->usedIds()[$asset->id])) {
            return true;
        }

        foreach (DemoMediaSeeder::ASSETS as $definition) {
            if ($definition['uuid'] === $asset->uuid) {
                return $asset->alt !== $definition['alt'];
            }
        }

        return true;
    }

    public function describe(Model $record): string
    {
        return $this->asset($record)->original_name;
    }

    public function delete(Model $record, User $actor): void
    {
        $this->deleteMediaAsset->handle($this->asset($record), $actor);
    }

    /**
     * @return array<int, true>
     */
    private function usedIds(): array
    {
        if ($this->usedIds !== null) {
            return $this->usedIds;
        }

        $removedArticleIds = $this->removableIds($this->demoArticles);
        $removedPageIds = $this->removableIds($this->demoPages);
        $ids = [];

        $settings = SiteSetting::query()->find(SiteSetting::SINGLETON_ID);
        array_push($ids, ...array_filter([
            $settings?->logo_media_id,
            $settings?->og_image_media_id,
            $settings?->favicon_media_id,
            $settings?->app_icon_media_id,
            NewsletterSetting::current()->lead_magnet_media_id,
        ]));

        $columns = [
            Article::withTrashed()->whereNotIn('id', $removedArticleIds)->pluck('cover_media_id'),
            ArticleTranslation::query()->whereNotIn('article_id', $removedArticleIds)->pluck('og_image_media_id'),
            PageTranslation::query()->whereNotIn('page_id', $removedPageIds)->pluck('og_image_media_id'),
            Service::query()->pluck('cover_media_id'),
            Service::query()->pluck('og_image_media_id'),
            Project::query()->pluck('cover_media_id'),
            Project::query()->pluck('og_image_media_id'),
        ];

        foreach ($columns as $column) {
            foreach ($column->filter() as $id) {
                $ids[] = (int) $id;
            }
        }

        $bodies = [
            ArticleTranslation::query()->whereNotIn('article_id', $removedArticleIds)->pluck('body'),
            PageTranslation::query()->whereNotIn('page_id', $removedPageIds)->pluck('body'),
            Service::query()->pluck('body'),
            ServiceTranslation::query()->pluck('body'),
            Project::query()->pluck('body'),
            ProjectTranslation::query()->pluck('body'),
        ];

        foreach ($bodies as $collection) {
            foreach ($collection as $body) {
                if (is_array($body)) {
                    self::collectImageIds($body, $ids);
                }
            }
        }

        $sections = [
            HomeSection::query()->get(),
            PageSection::query()->whereNotIn('page_id', $removedPageIds)->get(),
            ContentBlock::query()->get(),
        ];

        foreach ($sections as $collection) {
            foreach ($collection as $section) {
                self::collectSectionImageIds($section->content->toArray(), $ids);
            }
        }

        $markdowns = [
            ArticleTranslation::query()->whereNotIn('article_id', $removedArticleIds)->pluck('body_markdown'),
            PageTranslation::query()->whereNotIn('page_id', $removedPageIds)->pluck('body_markdown'),
        ];

        foreach ($markdowns as $collection) {
            foreach ($collection as $markdown) {
                if (is_string($markdown)) {
                    array_push($ids, ...$this->markdown->mediaIds($markdown));
                }
            }
        }

        return $this->usedIds = array_fill_keys($ids, true);
    }

    /**
     * Ids of the sample records the provider removes (unedited ones).
     *
     * @return list<int>
     */
    private function removableIds(DemoContentProvider $provider): array
    {
        $ids = [];

        foreach ($provider->records() as $record) {
            if (! $provider->isModifiedSinceSeed($record)) {
                $ids[] = (int) $record->getKey();
            }
        }

        return $ids;
    }

    /**
     * @param  array<mixed>  $node  Rich text node.
     * @param  list<int>  $ids
     */
    private static function collectImageIds(array $node, array &$ids): void
    {
        $mediaId = $node['attrs']['mediaId'] ?? null;

        if (($node['type'] ?? null) === 'image' && is_int($mediaId)) {
            $ids[] = $mediaId;
        }

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) {
                self::collectImageIds($child, $ids);
            }
        }
    }

    /**
     * The `imageId` and `photoId` fields anywhere in a section content.
     *
     * @param  array<mixed>  $content
     * @param  list<int>  $ids
     */
    private static function collectSectionImageIds(array $content, array &$ids): void
    {
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                self::collectSectionImageIds($value, $ids);
            } elseif (($key === 'imageId' || $key === 'photoId') && is_int($value)) {
                $ids[] = $value;
            }
        }
    }

    private function asset(Model $record): MediaAsset
    {
        if (! $record instanceof MediaAsset) {
            throw new InvalidArgumentException('Expected a media asset.');
        }

        return $record;
    }
}
