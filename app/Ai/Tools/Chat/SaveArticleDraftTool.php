<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Content\CreateArticle;
use App\Actions\Content\DuplicateArticle;
use App\Actions\Content\UpdateArticle;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\SavesWorkingCopy;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Enums\PublicationStatus;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\Articles\ArticleInputRules;
use App\Models\Article;
use App\Models\ArticleTranslation;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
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
    use RespondsWithChatResult, SavesWorkingCopy, ValidatesChatInput;

    public const string TITLE_REQUIRED = 'Tytuł artykułu jest wymagany.';

    public const string SLUG_TAKEN = 'Podany slug jest już zajęty.';

    public const string SLUG_LOCKED = 'Adres opublikowanej treści zostaje bez zmian i kopia robocza go nie zmienia. Zapisz ponownie bez pola slug.';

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
        } catch (ChangeSetClosed) {
            return $this->refused(self::CLOSED);
        } catch (AuthorizationException $exception) {
            return $this->refused($exception->getMessage());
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
                ->description('Address of the article; derived from the title when left out. Leave it out when changing an existing record: a published record keeps its address.'),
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

        $input = $this->input(null, $arguments);

        if ($input === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        if (($error = $this->firstError($input, $this->rules($input, null))) !== null) {
            return $this->refused($error);
        }

        $article = app(ChangeRecorder::class)->create(
            $this->context->set,
            fn (): Article => app(CreateArticle::class)->handle(
                $this->context->user,
                null,
                app(ArticleInputRules::class)->toInput($input),
            ),
        );

        return $this->saved($article, 'admin.articles.edit', $this->withUnverifiedWarning($this->context, 'Zapisano nowy szkic artykułu.', $arguments));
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

        if (($elsewhere = $this->refusalForOtherSets($this->context, $article)) !== null) {
            return $this->refused($elsewhere);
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
        $existing = $this->storedText($article);

        $input = $this->input($article, $arguments);

        if ($input === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        if (($error = $this->firstError($input, $this->rules($input, $article->id))) !== null) {
            return $this->refused($error);
        }

        $translations = app(ArticleInputRules::class)->toInput($input);

        app(ChangeRecorder::class)->update($this->context->set, $article, fn (): Article => app(UpdateArticle::class)->handle(
            $article,
            $this->context->user,
            $article->cover_media_id,
            $translations,
            $this->activeLocales(),
            $this->version($article),
        ));

        return $this->saved($article, 'admin.articles.edit', $this->withUnverifiedWarning($this->context, 'Zapisano zmiany szkicu artykułu.', $arguments, $existing));
    }

    /**
     * A published article is never written: its working copy (a draft
     * duplicate) is created and changed instead, and the entry remembers
     * the original.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function changeWorkingCopy(Article $article, array $arguments): string
    {
        $slug = trim((string) ($arguments['slug'] ?? ''));

        if ($slug !== '') {
            if (! $this->isOwnSlug($article, $slug)) {
                return $this->refused(self::SLUG_LOCKED);
            }

            unset($arguments['slug']);
        }

        $existing = $this->storedText($article);

        if (($denied = $this->context->authorize('duplicate', $article)) !== null) {
            return $this->refused($denied);
        }

        $copy = $this->createWorkingCopy(
            $this->context,
            $article,
            fn (Article $source): Article => app(DuplicateArticle::class)->handle($source, $this->context->user),
            function (Article $copy) use ($arguments): Article {
                $input = $this->input($copy, $arguments);

                if ($input === null) {
                    throw ValidationException::withMessages(['title' => self::TITLE_REQUIRED]);
                }

                if (($error = $this->firstError($input, $this->rules($input, $copy->id))) !== null) {
                    throw ValidationException::withMessages(['content' => $error]);
                }

                return app(UpdateArticle::class)->handle(
                    $copy,
                    $this->context->user,
                    $copy->cover_media_id,
                    app(ArticleInputRules::class)->toInput($input),
                    $this->activeLocales(),
                    $this->version($copy),
                );
            },
        );

        return $this->saved($copy, 'admin.articles.edit', $this->withUnverifiedWarning($this->context, "Zapisano kopię roboczą artykułu #{$article->id}; wersja na żywo bez zmian.", $arguments, $existing));
    }

    /**
     * The panel payload of every active language: the stored texts, with the
     * texts of the message language laid over them. A language without a
     * stored translation keeps none. Every translation stays a draft.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null Null when the title is missing.
     */
    private function input(?Article $article, array $arguments): ?array
    {
        $stored = $article === null
            ? collect()
            : $article->translations()->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)->get()->keyBy('locale');
        $translations = [];

        foreach ($this->activeLocales() as $locale) {
            /** @var ArticleTranslation|null $translation */
            $translation = $stored->get($locale);
            $target = $locale === $this->context->locale ? $arguments : [];
            $title = trim((string) ($target['title'] ?? '')) ?: (string) $translation?->title;

            if ($title === '') {
                if ($locale === $this->context->locale) {
                    return null;
                }

                continue;
            }

            $slug = $this->freeSlug(
                $target,
                $title,
                $translation?->slug,
                fn (string $slug): bool => $this->slugIsFree($slug, $translation?->slug),
                'artykul',
            );

            if ($slug === null) {
                throw ValidationException::withMessages(['slug' => self::SLUG_TAKEN]);
            }

            $markdown = array_key_exists('body_markdown', $target)
                ? $this->text($target, 'body_markdown')
                : $translation?->body_markdown;

            $translations[$locale] = [
                'title' => $title,
                'slug' => $slug,
                'excerpt' => array_key_exists('excerpt', $target)
                    ? $this->text($target, 'excerpt')
                    : $translation?->excerpt,
                'meta_description' => array_key_exists('meta_description', $target)
                    ? $this->text($target, 'meta_description')
                    : $translation?->meta_description,
                // A Markdown body replaces the rich text document.
                'body' => $markdown === null ? $translation?->body : null,
                'body_markdown' => $markdown,
                'status' => PublicationStatus::Draft->value,
                'published_on' => null,
                'seo_title' => $translation?->seo_title,
                'focus_keyword' => $translation?->focus_keyword,
                'noindex' => (bool) ($translation->noindex ?? false),
                'og_image_media_id' => $translation?->og_image_media_id,
            ];
        }

        return [
            'cover_media_id' => $article?->cover_media_id,
            'translations' => $translations,
        ];
    }

    /**
     * The rules of the article form, so the model can store nothing a human
     * editor could not store.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, list<mixed>>
     */
    private function rules(array $input, ?int $ignoreArticleId): array
    {
        return app(ArticleInputRules::class)->rules($this->ruleRequest($input), $ignoreArticleId);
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

    /**
     * Whether the address is one the article already has: a published article
     * keeps its address, so the model repeating it is not a change.
     */
    private function isOwnSlug(Article $article, string $slug): bool
    {
        return $article->translations()
            ->withoutGlobalScope(ArticleTranslation::LIVE_PARENT_SCOPE)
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
     * @return list<string>
     */
    private function activeLocales(): array
    {
        return app(LocalizationConfig::class)->getPublicLocales();
    }
}
