<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Content\CreateArticle;
use App\Actions\Content\DuplicateArticle;
use App\Actions\Content\UpdateArticle;
use App\Data\Content\ArticleTranslationInputData;
use App\Enums\PublicationStatus;
use App\Exceptions\ChangeSetFull;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Saves the texts of one article as a draft in the change set of the
 * message. Without an id a new draft article is created; with an id a draft
 * article is updated, and a published article is only ever changed through a
 * working copy (a draft duplicate), so nothing a visitor sees changes before
 * the person publishes the set.
 */
final class SaveArticleDraftTool implements Tool
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string TITLE_REQUIRED = 'Tytuł artykułu jest wymagany.';

    public const string SLUG_TAKEN = 'Podany slug jest już zajęty.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the texts of one article as a draft in the language of the message. '
            .'Without an id a new draft article is created; with the id of a draft article the article is updated; '
            .'with the id of a published article a draft working copy is created and changed, and the live article stays as it is.';
    }

    /**
     * Execute the tool.
     */
    public function handle(Request $request): string
    {
        $arguments = $request->all();
        $id = isset($arguments['id']) && $arguments['id'] !== '' ? (int) $arguments['id'] : null;

        try {
            return $id === null ? $this->create($arguments) : $this->change($id, $arguments);
        } catch (ChangeSetFull) {
            return $this->refused(self::FULL);
        } catch (ValidationException $exception) {
            return $this->refused($exception->validator->errors()->first());
        }
    }

    /**
     * Get the tool's schema definition.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()
                ->description('Id of the article to change; leave it out to create a new draft article.'),
            'title' => $schema->string()
                ->description('Title of the article in the language of the message.')
                ->required(),
            'slug' => $schema->string()
                ->description('Address of the article; derived from the title when left out.'),
            'excerpt' => $schema->string()
                ->description('Short lead of the article shown on lists.'),
            'meta_description' => $schema->string()
                ->description('Short description for search engines.'),
            'body_markdown' => $schema->string()
                ->description('Body of the article as Markdown text.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): string
    {
        if (($denied = $this->context->authorize('create', Article::class)) !== null) {
            return $this->refused($denied);
        }

        $title = trim((string) ($arguments['title'] ?? ''));

        if ($title === '') {
            return $this->refused(self::TITLE_REQUIRED);
        }

        $slug = $this->freeSlug($arguments, $title, null);

        if ($slug === null) {
            return $this->refused(self::SLUG_TAKEN);
        }

        $input = new ArticleTranslationInputData(
            title: $title,
            slug: $slug,
            excerpt: $this->text($arguments, 'excerpt'),
            metaDescription: $this->text($arguments, 'meta_description'),
            body: null,
            bodyMarkdown: $this->text($arguments, 'body_markdown'),
            status: PublicationStatus::Draft,
            publishedOn: null,
        );

        $article = app(ChangeRecorder::class)->create(
            $this->context->set,
            fn (): Article => app(CreateArticle::class)->handle($this->context->user, null, [$this->context->locale => $input]),
        );

        return $this->saved($article, 'Zapisano nowy szkic artykułu.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function change(int $id, array $arguments): string
    {
        $article = Article::query()->find($id);

        if ($article === null) {
            return $this->refused(self::NOT_FOUND);
        }

        if (($denied = $this->context->authorize('update', $article)) !== null) {
            return $this->refused($denied);
        }

        return $this->isPublished($article)
            ? $this->changeWorkingCopy($article, $arguments)
            : $this->changeDraft($article, $arguments);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function changeDraft(Article $article, array $arguments): string
    {
        $translations = $this->translations($article, $arguments);

        if ($translations === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        app(ChangeRecorder::class)->update($this->context->set, $article, fn (): Article => app(UpdateArticle::class)->handle(
            $article,
            $this->context->user,
            $article->cover_media_id,
            $translations,
            $this->activeLocales(),
            $this->version($article),
        ));

        return $this->saved($article, 'Zapisano zmiany szkicu artykułu.');
    }

    /**
     * A published article is never written: its working copy (a draft
     * duplicate) is created and changed instead, and the entry remembers the
     * original.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function changeWorkingCopy(Article $article, array $arguments): string
    {
        if (($denied = $this->context->authorize('duplicate', $article)) !== null) {
            return $this->refused($denied);
        }

        $original = app(ChangeRecorder::class)->snapshot($article);

        $copy = app(ChangeRecorder::class)->create($this->context->set, function () use ($article, $arguments): Article {
            $copy = app(DuplicateArticle::class)->handle($article, $this->context->user);
            $translations = $this->translations($copy, $arguments);

            if ($translations === null) {
                throw ValidationException::withMessages(['title' => self::TITLE_REQUIRED]);
            }

            return app(UpdateArticle::class)->handle(
                $copy,
                $this->context->user,
                $copy->cover_media_id,
                $translations,
                $this->activeLocales(),
                $this->version($copy),
            );
        });

        $this->linkWorkingCopy($copy, $article, $original);

        return $this->saved($copy, "Zapisano kopię roboczą artykułu #{$article->id}; wersja na żywo bez zmian.");
    }

    /**
     * The inputs of every active language: the stored texts, with the texts
     * of the message language laid over them. A language without a stored
     * translation keeps none. Every input stays a draft.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, ArticleTranslationInputData>|null Null when the title is missing.
     */
    private function translations(Article $article, array $arguments): ?array
    {
        $stored = $article->translations()->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)->get()->keyBy('locale');
        $inputs = [];

        foreach ($this->activeLocales() as $locale) {
            $translation = $stored->get($locale);
            $target = $locale === $this->context->locale ? $arguments : [];
            $title = trim((string) ($target['title'] ?? '')) ?: (string) $translation?->title;

            if ($title === '') {
                if ($locale !== $this->context->locale) {
                    continue;
                }

                return null;
            }

            $slug = $this->freeSlug($target, $title, $translation?->slug);

            if ($slug === null) {
                throw ValidationException::withMessages(['slug' => self::SLUG_TAKEN]);
            }

            $markdown = array_key_exists('body_markdown', $target)
                ? $this->text($target, 'body_markdown')
                : $translation?->body_markdown;

            $inputs[$locale] = new ArticleTranslationInputData(
                title: $title,
                slug: $slug,
                excerpt: array_key_exists('excerpt', $target)
                    ? $this->text($target, 'excerpt')
                    : $translation?->excerpt,
                metaDescription: array_key_exists('meta_description', $target)
                    ? $this->text($target, 'meta_description')
                    : $translation?->meta_description,
                // A Markdown body replaces the rich text document.
                body: $markdown === null ? $translation?->body : null,
                bodyMarkdown: $markdown,
                status: PublicationStatus::Draft,
                publishedOn: null,
                seoTitle: $translation?->seo_title,
                focusKeyword: $translation?->focus_keyword,
                noindex: $translation?->noindex ?? false,
                ogImageMediaId: $translation?->og_image_media_id,
            );
        }

        return $inputs;
    }

    /**
     * The slug to store: the requested one when it is free, otherwise one
     * derived from the title, with a number added while it is taken.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function freeSlug(array $arguments, string $title, ?string $stored): ?string
    {
        $requested = trim((string) ($arguments['slug'] ?? ''));

        if ($requested !== '') {
            return $this->slugIsFree($requested, $stored) ? $requested : null;
        }

        $base = $stored ?? (Str::slug($title) ?: 'artykul');

        if ($this->slugIsFree($base, $stored)) {
            return $base;
        }

        foreach (range(2, 50) as $number) {
            if ($this->slugIsFree("{$base}-{$number}", $stored)) {
                return "{$base}-{$number}";
            }
        }

        return null;
    }

    private function slugIsFree(string $slug, ?string $stored): bool
    {
        if ($slug === $stored) {
            return true;
        }

        return ! ArticleTranslation::query()
            ->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)
            ->where('locale', $this->context->locale)
            ->where('slug', $slug)
            ->exists();
    }

    private function isPublished(Article $article): bool
    {
        return $article->translations()
            ->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)
            ->where('status', PublicationStatus::Published->value)
            ->exists();
    }

    /**
     * Remember on the entry of the copy which article it was made from and
     * what that article held, so publishing the set can move the copy onto
     * it.
     *
     * @param  array<string, mixed>  $original
     */
    private function linkWorkingCopy(Article $copy, Article $article, array $original): void
    {
        $entry = $this->context->set->entries()
            ->where('subject_type', $copy->getMorphClass())
            ->where('subject_id', $copy->getKey())
            ->orderByDesc('position')
            ->first();

        $entry?->forceFill([
            'after' => [
                ...($entry->after ?? []),
                '_working_copy_of' => $article->id,
                '_original' => $original,
            ],
        ])->save();
    }

    /**
     * @return list<string>
     */
    private function activeLocales(): array
    {
        return app(LocalizationConfig::class)->getPublicLocales();
    }

    private function version(Article $article): string
    {
        return $article->updated_at?->toDateTimeString() ?? now()->toDateTimeString();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function saved(Article $article, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $article->id,
            'editUrl' => route('admin.articles.edit', $article),
            'message' => $message,
        ]);
    }

    private function refused(string $message): string
    {
        return $this->encode([
            'status' => 'refused',
            'id' => null,
            'editUrl' => null,
            'message' => $message,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encode(array $payload): string
    {
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
