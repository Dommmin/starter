<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Content\CreatePage;
use App\Actions\Content\DuplicatePage;
use App\Actions\Content\UpdatePage;
use App\Data\Content\PageTranslationInputData;
use App\Enums\PublicationStatus;
use App\Exceptions\ChangeSetFull;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Saves the texts of one page as a draft in the change set of the message.
 * Without an id a new draft page is created; with an id a draft page is
 * updated, and a published page is only ever changed through a working copy
 * (a draft duplicate), so nothing a visitor sees changes before the person
 * publishes the set.
 */
final class SavePageDraftTool implements Tool
{
    public const string FULL = 'Zestaw pełny: opublikuj albo odrzuć go przed dalszymi zmianami.';

    public const string NOT_FOUND = 'Nie znaleziono rekordu o podanym id.';

    public const string TITLE_REQUIRED = 'Tytuł strony jest wymagany.';

    public const string SLUG_TAKEN = 'Podany slug jest już zajęty.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the texts of one page as a draft in the language of the message. '
            .'Without an id a new draft page is created; with the id of a draft page the page is updated; '
            .'with the id of a published page a draft working copy is created and changed, and the live page stays as it is.';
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
                ->description('Id of the page to change; leave it out to create a new draft page.'),
            'title' => $schema->string()
                ->description('Title of the page in the language of the message.')
                ->required(),
            'slug' => $schema->string()
                ->description('Address of the page; derived from the title when left out.'),
            'meta_description' => $schema->string()
                ->description('Short description for search engines.'),
            'body_markdown' => $schema->string()
                ->description('Body of the page as Markdown text.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function create(array $arguments): string
    {
        if (($denied = $this->context->authorize('create', Page::class)) !== null) {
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

        $input = new PageTranslationInputData(
            title: $title,
            slug: $slug,
            metaDescription: $this->text($arguments, 'meta_description'),
            body: null,
            bodyMarkdown: $this->text($arguments, 'body_markdown'),
            status: PublicationStatus::Draft,
        );

        $page = app(ChangeRecorder::class)->create(
            $this->context->set,
            fn (): Page => app(CreatePage::class)->handle($this->context->user, [$this->context->locale => $input]),
        );

        return $this->saved($page, 'Zapisano nowy szkic strony.');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function change(int $id, array $arguments): string
    {
        $page = Page::query()->find($id);

        if ($page === null) {
            return $this->refused(self::NOT_FOUND);
        }

        if (($denied = $this->context->authorize('update', $page)) !== null) {
            return $this->refused($denied);
        }

        return $this->isPublished($page)
            ? $this->changeWorkingCopy($page, $arguments)
            : $this->changeDraft($page, $arguments);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function changeDraft(Page $page, array $arguments): string
    {
        $translations = $this->translations($page, $arguments);

        if ($translations === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        app(ChangeRecorder::class)->update($this->context->set, $page, fn (): Page => app(UpdatePage::class)->handle(
            $page,
            $this->context->user,
            $translations,
            $this->activeLocales(),
            $this->version($page),
        ));

        return $this->saved($page, 'Zapisano zmiany szkicu strony.');
    }

    /**
     * A published page is never written: its working copy (a draft duplicate)
     * is created and changed instead, and the entry remembers the original.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function changeWorkingCopy(Page $page, array $arguments): string
    {
        if (($denied = $this->context->authorize('duplicate', $page)) !== null) {
            return $this->refused($denied);
        }

        $original = app(ChangeRecorder::class)->snapshot($page);

        $copy = app(ChangeRecorder::class)->create($this->context->set, function () use ($page, $arguments): Page {
            $copy = app(DuplicatePage::class)->handle($page, $this->context->user);
            $translations = $this->translations($copy, $arguments);

            if ($translations === null) {
                throw ValidationException::withMessages(['title' => self::TITLE_REQUIRED]);
            }

            return app(UpdatePage::class)->handle(
                $copy,
                $this->context->user,
                $translations,
                $this->activeLocales(),
                $this->version($copy),
            );
        });

        $this->linkWorkingCopy($copy, $page, $original);

        return $this->saved($copy, "Zapisano kopię roboczą strony #{$page->id}; wersja na żywo bez zmian.");
    }

    /**
     * The inputs of every active language: the stored texts, with the texts
     * of the message language laid over them. A language without a stored
     * translation keeps none. Every input stays a draft.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, PageTranslationInputData>|null Null when the title is missing.
     */
    private function translations(Page $page, array $arguments): ?array
    {
        $stored = $page->translations()->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)->get()->keyBy('locale');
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

            $inputs[$locale] = new PageTranslationInputData(
                title: $title,
                slug: $slug,
                metaDescription: array_key_exists('meta_description', $target)
                    ? $this->text($target, 'meta_description')
                    : $translation?->meta_description,
                // A Markdown body replaces the rich text document.
                body: $markdown === null ? $translation?->body : null,
                bodyMarkdown: $markdown,
                status: PublicationStatus::Draft,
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

        $base = $stored ?? (Str::slug($title) ?: 'strona');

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

        return ! PageTranslation::query()
            ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
            ->where('locale', $this->context->locale)
            ->where('slug', $slug)
            ->exists();
    }

    private function isPublished(Page $page): bool
    {
        return $page->translations()
            ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
            ->where('status', PublicationStatus::Published->value)
            ->exists();
    }

    /**
     * Remember on the entry of the copy which page it was made from and what
     * that page held, so publishing the set can move the copy onto it.
     *
     * @param  array<string, mixed>  $original
     */
    private function linkWorkingCopy(Page $copy, Page $page, array $original): void
    {
        $entry = $this->context->set->entries()
            ->where('subject_type', $copy->getMorphClass())
            ->where('subject_id', $copy->getKey())
            ->orderByDesc('position')
            ->first();

        $entry?->forceFill([
            'after' => [
                ...($entry->after ?? []),
                '_working_copy_of' => $page->id,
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

    private function version(Page $page): string
    {
        return $page->updated_at?->toDateTimeString() ?? now()->toDateTimeString();
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function text(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : null;
    }

    private function saved(Page $page, string $message): string
    {
        return $this->encode([
            'status' => 'saved',
            'id' => $page->id,
            'editUrl' => route('admin.pages.edit', $page),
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
