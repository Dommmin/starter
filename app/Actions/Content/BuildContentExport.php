<?php

namespace App\Actions\Content;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Enums\Permission;
use App\Models\Article;
use App\Models\ArticleCta;
use App\Models\ArticleSeries;
use App\Models\ContentBlock;
use App\Models\Faq;
use App\Models\MediaAsset;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Redirect;
use App\Models\SiteSetting;
use App\Models\Tag;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The content of the site as one array for a JSON download, so the owner can
 * take it elsewhere. It is not a backup: media files, settings and accounts
 * are missing and nothing imports this file.
 *
 * Every field is listed on purpose. Accounts, form submissions, audit
 * entries, settings with secrets and trashed records are never included.
 */
class BuildContentExport
{
    public const int VERSION = 1;

    private const array TRANSLATION = ['locale', 'title', 'slug', 'meta_description', 'seo_title', 'focus_keyword', 'noindex', 'og_image_media_id', 'body', 'body_markdown', 'status', 'published_at'];

    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $actor): array
    {
        $export = [
            'version' => self::VERSION,
            'exported_at' => now()->toIso8601String(),
            ...array_map(fn (array $type): array => $type[1](), $this->types()),
        ];

        // The audit log needs a subject; the export concerns the whole site.
        $this->audit->handle(AuditAction::ResourceExported, SiteSetting::query()->find(SiteSetting::SINGLETON_ID) ?? new SiteSetting, $actor, [
            'resource' => RecordAuditEvent::change(null, 'content'),
        ]);

        return $export;
    }

    /**
     * The view permissions of the sections whose records the archive holds.
     * It carries full bodies, so a section that has a permission to view one
     * record asks for it beside the permission to list.
     *
     * @return list<Permission>
     */
    public function requiredPermissions(): array
    {
        $required = [];
        foreach (array_column($this->types(), 0) as $list) {
            $view = Permission::tryFrom(Str::before($list->value, '.').'.view');
            foreach ($view === null ? [$list] : [$list, $view] as $permission) {
                $required[$permission->value] = $permission;
            }
        }

        return array_values($required);
    }

    /**
     * Every record type of the archive: the permission to list its section and
     * its rows. A type cannot be added without naming the permission.
     *
     * @return array<string, array{0: Permission, 1: Closure(): array<int, array<string, mixed>>}>
     */
    private function types(): array
    {
        return [
            'pages' => [Permission::PagesViewAny, fn (): array => Page::query()->with(['translations', 'sections' => fn ($query) => $query->orderBy('locale')->orderBy('position')])->orderBy('id')->get()
                ->map(fn (Page $page): array => [
                    ...$this->fields($page, ['id', 'layout_mode']),
                    'translations' => $this->list($page->translations, self::TRANSLATION),
                    'sections' => $this->list($page->sections, ['locale', 'type', 'position', 'enabled', 'content', 'content_block_id']),
                ])->all()],
            'articles' => [Permission::ArticlesViewAny, fn (): array => Article::query()->with(['translations', 'tags'])->orderBy('id')->get()
                ->map(fn (Article $article): array => [
                    ...$this->fields($article, ['id', 'cover_media_id', 'series_id', 'series_part']),
                    'translations' => $this->list($article->translations, [...self::TRANSLATION, 'excerpt']),
                    'tag_ids' => $article->tags->modelKeys(),
                ])->all()],
            'article_series' => [Permission::ArticlesViewAny, fn (): array => $this->list(ArticleSeries::query()->orderBy('id')->get(), ['id', 'name'])],
            'article_ctas' => [Permission::ArticlesViewAny, fn (): array => ArticleCta::query()->with('tags')->orderBy('id')->get()
                ->map(fn (ArticleCta $cta): array => [
                    ...$this->fields($cta, ['id', 'content', 'is_default', 'enabled', 'sort_order']),
                    'tag_ids' => $cta->tags->modelKeys(),
                ])->all()],
            'tags' => [Permission::TagsViewAny, fn (): array => $this->list(Tag::query()->orderBy('id')->get(), ['id', 'slug', 'name'])],
            'faqs' => [Permission::FaqsViewAny, fn (): array => $this->list(Faq::query()->orderBy('locale')->orderBy('position')->get(), ['id', 'locale', 'question', 'answer', 'position', 'published'])],
            'content_blocks' => [Permission::PagesViewAny, fn (): array => $this->list(ContentBlock::query()->orderBy('id')->get(), ['id', 'name', 'locale', 'type', 'content'])],
            'menu_items' => [Permission::MenuItemsViewAny, fn (): array => $this->list(MenuItem::query()->orderBy('id')->get(), ['id', 'parent_id', 'location', 'locale', 'position', 'type', 'page_id', 'article_id', 'anchor', 'url', 'label', 'open_in_new_tab'])],
            'redirects' => [Permission::RedirectsViewAny, fn (): array => $this->list(Redirect::query()->orderBy('id')->get(), ['source_path', 'target', 'status_code', 'is_active'])],
            // Descriptions only; the files stay on the media disk.
            'media' => [Permission::MediaAssetsViewAny, fn (): array => $this->list(MediaAsset::query()->orderBy('id')->get(), ['id', 'original_name', 'mime', 'size', 'width', 'height', 'alt'])],
        ];
    }

    /**
     * @param  iterable<int, Model>  $models
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    private function list(iterable $models, array $fields): array
    {
        $rows = [];
        foreach ($models as $model) {
            $rows[] = $this->fields($model, $fields);
        }

        return $rows;
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function fields(Model $model, array $fields): array
    {
        $row = [];
        foreach ($fields as $field) {
            $row[$field] = $model->getAttribute($field);
        }

        return $row;
    }
}
