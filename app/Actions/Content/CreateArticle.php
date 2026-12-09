<?php

namespace App\Actions\Content;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Content\ArticleTranslationInputData;
use App\Enums\AuditAction;
use App\Enums\PublicationStatus;
use App\Models\Article;
use App\Models\Tag;
use App\Models\User;
use App\Services\Content\ArticleSlugRedirects;
use App\Services\Content\RichTextRenderer;
use Illuminate\Support\Facades\DB;

/**
 * Create an article with its cover, tags and initial translations in one
 * transaction, together with its audit entries (`article.created`, and
 * `article.published` when any translation starts out published).
 */
class CreateArticle
{
    public function __construct(
        private readonly RichTextRenderer $richText,
        private readonly ArticleSlugRedirects $redirects,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  array<string, ArticleTranslationInputData>  $translations  Keyed by locale.
     * @param  list<int>  $tagIds
     * @param  array{id: int|null, part: int|null}|null  $series
     */
    public function handle(User $actor, ?int $coverMediaId, array $translations, array $tagIds = [], ?bool $commentsEnabled = null, ?array $series = null): Article
    {
        return DB::transaction(function () use ($actor, $coverMediaId, $translations, $tagIds, $commentsEnabled, $series): Article {
            $article = Article::query()->create([
                'cover_media_id' => $coverMediaId,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
                'comments_enabled' => $commentsEnabled ?? true,
                'series_id' => $series['id'] ?? null,
                'series_part' => $series['part'] ?? null,
            ]);

            $changes = [];
            $published = [];

            if ($coverMediaId !== null) {
                $changes['cover_media_id'] = RecordAuditEvent::change(null, $coverMediaId);
            }

            if ($article->series_id !== null) {
                $changes['series'] = RecordAuditEvent::change(null, "{$article->series_id}:{$article->series_part}");
            }

            if ($tagIds !== []) {
                $article->tags()->sync($tagIds);
                $changes['tags'] = RecordAuditEvent::change(null, Tag::slugsOf($tagIds));
            }

            foreach ($translations as $locale => $input) {
                $this->redirects->claim($locale, $input->slug);

                $publishedAt = $input->resolvePublishedAt(null);

                $article->translations()->create([
                    'locale' => $locale,
                    'title' => $input->title,
                    'slug' => $input->slug,
                    'excerpt' => $input->excerpt,
                    'meta_description' => $input->metaDescription,
                    'seo_title' => $input->seoTitle,
                    'focus_keyword' => $input->focusKeyword,
                    'noindex' => $input->noindex,
                    'og_image_media_id' => $input->ogImageMediaId,
                    'body' => $input->body === null ? null : $this->richText->sanitize($input->body),
                    'body_markdown' => $input->bodyMarkdown,
                    'status' => $input->status,
                    'published_at' => $publishedAt,
                ]);

                $changes["{$locale}.title"] = RecordAuditEvent::change(null, $input->title);
                $changes["{$locale}.slug"] = RecordAuditEvent::change(null, $input->slug);
                $changes["{$locale}.status"] = RecordAuditEvent::change(null, $input->status->value);

                if ($publishedAt !== null) {
                    $changes["{$locale}.published_at"] = RecordAuditEvent::change(null, $publishedAt->toIso8601String());
                }

                if ($input->body !== null) {
                    $changes["{$locale}.body"] = RecordAuditEvent::redacted();
                }

                if ($input->bodyMarkdown !== null) {
                    $changes["{$locale}.body_markdown"] = RecordAuditEvent::redacted();
                }

                if ($input->status === PublicationStatus::Published) {
                    $published["{$locale}.status"] = RecordAuditEvent::change(null, PublicationStatus::Published->value);
                }
            }

            $this->audit->handle(AuditAction::ArticleCreated, $article, $actor, $changes);

            if ($published !== []) {
                $this->audit->handle(AuditAction::ArticlePublished, $article, $actor, $published);
            }

            return $article;
        });
    }
}
