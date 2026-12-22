<?php

namespace App\Ai\Tools\Chat;

use App\Actions\Content\CreatePage;
use App\Actions\Content\DuplicatePage;
use App\Actions\Content\UpdatePage;
use App\Ai\Tools\Chat\Concerns\RespondsWithChatResult;
use App\Ai\Tools\Chat\Concerns\SavesWorkingCopy;
use App\Ai\Tools\Chat\Concerns\ValidatesChatInput;
use App\Data\Home\ContactContentData;
use App\Enums\HomeSectionType;
use App\Enums\PublicationStatus;
use App\Exceptions\ChangeSetClosed;
use App\Exceptions\ChangeSetFull;
use App\Http\Requests\Admin\HomeSections\HomeSectionContentRules;
use App\Http\Requests\Admin\Pages\PageTranslationRules;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Services\ChangeLog\ChangeRecorder;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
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
    use RespondsWithChatResult, SavesWorkingCopy, ValidatesChatInput;

    public const string TITLE_REQUIRED = 'Tytuł strony jest wymagany.';

    public const string SLUG_TAKEN = 'Podany slug jest już zajęty.';

    public const string SLUG_LOCKED = 'Adres opublikowanej treści zostaje bez zmian i kopia robocza go nie zmienia. Zapisz ponownie bez pola slug.';

    public const string NO_BODY_ON_SECTIONS = 'Strona z formularzem nie wyświetla treści body. Pomiń body_markdown, a wstęp podaj w form_intro.';

    public function __construct(private readonly ChatToolContext $context) {}

    /**
     * Get the description of the tool's purpose.
     */
    public function description(): string
    {
        return 'Saves the texts of one page as a draft in the language of the message. '
            .'Without an id a new draft page is created; with the id of a draft page the page is updated; '
            .'with the id of a published page a draft working copy is created and changed, and the live page stays as it is. '
            .'With contact_form the page shows a real contact form under a short intro instead of a text body.';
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
                ->description('Id of the page to change; leave it out to create a new draft page.'),
            'title' => $schema->string()
                ->description('Title of the page in the language of the message.')
                ->required(),
            'slug' => $schema->string()
                ->description('Address of the page; derived from the title when left out. Leave it out when changing an existing record: a published record keeps its address.'),
            'meta_description' => $schema->string()
                ->description('Short description for search engines.'),
            'body_markdown' => $schema->string()
                ->description('Body of the page as Markdown text.'),
            'contact_form' => $schema->boolean()
                ->description('True for the contact page: it shows the site contact form. Leave body_markdown out.'),
            'form_intro' => $schema->string()
                ->description('Plain text above the contact form, at most 500 characters.'),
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

        $input = $this->input(null, $arguments);

        if ($input === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        if (($error = $this->firstError($input, $this->rules($input, null))) !== null) {
            return $this->refused($error);
        }

        $form = ($arguments['contact_form'] ?? false) === true;

        if ($form && filled($arguments['body_markdown'] ?? null)) {
            return $this->refused(self::NO_BODY_ON_SECTIONS);
        }

        $sections = $form ? $this->contactSections(null, $input, $arguments) : [];

        $page = app(ChangeRecorder::class)->create(
            $this->context->set,
            function () use ($input, $form, $sections): Page {
                $page = app(CreatePage::class)->handle(
                    $this->context->user,
                    app(PageTranslationRules::class)->toInput($input),
                    $form ? 'sections' : 'rich_text',
                );
                $this->putContactSections($page, $sections);

                return $page;
            },
        );

        return $this->saved($page, 'admin.pages.edit', $this->withUnverifiedWarning($this->context, 'Zapisano nowy szkic strony.', $arguments));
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

        if (($elsewhere = $this->refusalForOtherSets($this->context, $page)) !== null) {
            return $this->refused($elsewhere);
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
        $existing = $this->storedText($page);

        $input = $this->input($page, $arguments);

        if ($input === null) {
            return $this->refused(self::TITLE_REQUIRED);
        }

        if (($error = $this->firstError($input, $this->rules($input, $page->id))) !== null) {
            return $this->refused($error);
        }

        app(ChangeRecorder::class)->update($this->context->set, $page, fn (): Page => $this->write($page, $input, $arguments));

        return $this->saved($page, 'admin.pages.edit', $this->withUnverifiedWarning($this->context, 'Zapisano zmiany szkicu strony.', $arguments, $existing));
    }

    /**
     * A published page is never written: its working copy (a draft duplicate)
     * is created and changed instead, and the entry remembers the original.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function changeWorkingCopy(Page $page, array $arguments): string
    {
        $slug = trim((string) ($arguments['slug'] ?? ''));

        if ($slug !== '') {
            if (! $this->isOwnSlug($page, $slug)) {
                return $this->refused(self::SLUG_LOCKED);
            }

            unset($arguments['slug']);
        }

        $existing = $this->storedText($page);

        if (($denied = $this->context->authorize('duplicate', $page)) !== null) {
            return $this->refused($denied);
        }

        $copy = $this->createWorkingCopy(
            $this->context,
            $page,
            fn (Page $source): Page => app(DuplicatePage::class)->handle($source, $this->context->user),
            function (Page $copy) use ($arguments): Page {
                $input = $this->input($copy, $arguments);

                if ($input === null) {
                    throw ValidationException::withMessages(['title' => self::TITLE_REQUIRED]);
                }

                if (($error = $this->firstError($input, $this->rules($input, $copy->id))) !== null) {
                    throw ValidationException::withMessages(['content' => $error]);
                }

                return $this->write($copy, $input, $arguments);
            },
        );

        return $this->saved($copy, 'admin.pages.edit', $this->withUnverifiedWarning($this->context, "Zapisano kopię roboczą strony #{$page->id}; wersja na żywo bez zmian.", $arguments, $existing));
    }

    /**
     * Stores the texts of an existing page and, when asked for, its contact
     * form, which turns a text page into a page of sections.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $arguments
     */
    private function write(Page $page, array $input, array $arguments): Page
    {
        $form = ($arguments['contact_form'] ?? false) === true;

        if (($form || $page->layout_mode === 'sections') && filled($arguments['body_markdown'] ?? null)) {
            throw ValidationException::withMessages(['body_markdown' => self::NO_BODY_ON_SECTIONS]);
        }

        $sections = $form ? $this->contactSections($page, $input, $arguments) : [];

        $saved = app(UpdatePage::class)->handle(
            $page,
            $this->context->user,
            app(PageTranslationRules::class)->toInput($input),
            $this->activeLocales(),
            $this->version($page),
            $form ? 'sections' : null,
        );
        $this->putContactSections($saved, $sections);

        return $saved;
    }

    /**
     * The contact section to store per language, checked with the rules of
     * the panel form. A text page shows nothing but sections once converted,
     * so every language it has gets one.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $arguments
     * @return array<string, ContactContentData>
     */
    private function contactSections(?Page $page, array $input, array $arguments): array
    {
        $locales = $page?->layout_mode === 'sections'
            ? [$this->context->locale]
            : array_map(strval(...), array_keys($input['translations']));
        $intro = trim((string) ($arguments['form_intro'] ?? ''));
        $sections = [];

        foreach ($locales as $locale) {
            $stored = $page?->sections()->where('locale', $locale)->where('type', HomeSectionType::Contact->value)->first();
            /** @var ContactContentData|null $current */
            $current = $stored?->content;
            $content = [
                ...($current?->toArray() ?? (new ContactContentData(
                    title: mb_substr((string) $input['translations'][$locale]['title'], 0, 120),
                    showSteps: false,
                    showDetails: true,
                ))->toArray()),
                ...($locale === $this->context->locale && $intro !== '' ? ['description' => $intro] : []),
            ];

            if (($error = $this->firstError(['content' => $content], app(HomeSectionContentRules::class)->rules(HomeSectionType::Contact, $locale))) !== null) {
                throw ValidationException::withMessages(['form_intro' => $error]);
            }

            $sections[$locale] = ContactContentData::from($content);
        }

        return $sections;
    }

    /**
     * @param  array<string, ContactContentData>  $sections
     */
    private function putContactSections(Page $page, array $sections): void
    {
        foreach ($sections as $locale => $content) {
            $section = $page->sections()->where('locale', $locale)->where('type', HomeSectionType::Contact->value)->first();

            if ($section !== null) {
                $section->update(['content' => $content]);

                continue;
            }

            $page->sections()->create([
                'locale' => $locale,
                'type' => HomeSectionType::Contact,
                'position' => (int) $page->sections()->where('locale', $locale)->max('position') + 1,
                'enabled' => true,
                'content' => $content,
            ]);
        }
    }

    /**
     * The panel payload of every active language: the stored texts, with the
     * texts of the message language laid over them. A language without a
     * stored translation keeps none. Every translation stays a draft.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null Null when the title is missing.
     */
    private function input(?Page $page, array $arguments): ?array
    {
        $stored = $page === null
            ? collect()
            : $page->translations()->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)->get()->keyBy('locale');
        $translations = [];

        foreach ($this->activeLocales() as $locale) {
            /** @var PageTranslation|null $translation */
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
                'strona',
            );

            if ($slug === null) {
                throw ValidationException::withMessages(['slug' => self::SLUG_TAKEN]);
            }

            $markdown = array_key_exists('body_markdown', $target)
                ? $this->withoutRepeatedTitle($this->text($target, 'body_markdown'), $title)
                : $translation?->body_markdown;

            $translations[$locale] = [
                'title' => $title,
                'slug' => $slug,
                'meta_description' => array_key_exists('meta_description', $target)
                    ? $this->text($target, 'meta_description')
                    : $translation?->meta_description,
                // A Markdown body replaces the rich text document.
                'body' => $markdown === null ? $translation?->body : null,
                'body_markdown' => $markdown,
                'status' => PublicationStatus::Draft->value,
                'seo_title' => $translation?->seo_title,
                'focus_keyword' => $translation?->focus_keyword,
                'noindex' => (bool) ($translation->noindex ?? false),
                'og_image_media_id' => $translation?->og_image_media_id,
            ];
        }

        return ['translations' => $translations];
    }

    /**
     * The page shows its title as the heading, so a body that opens with the
     * same words would show them twice.
     */
    private function withoutRepeatedTitle(?string $markdown, string $title): ?string
    {
        if ($markdown === null) {
            return null;
        }

        return preg_replace('/\A\s*#{1,6}[ \t]+'.preg_quote($title, '/').'[ \t]*#*[ \t]*(\R+|\z)/iu', '', $markdown) ?? $markdown;
    }

    /**
     * The rules of the page form, so the model can store nothing a human
     * editor could not store.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, list<mixed>>
     */
    private function rules(array $input, ?int $ignorePageId): array
    {
        return app(PageTranslationRules::class)->rules($this->ruleRequest($input), $ignorePageId);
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

    /**
     * Whether the address is one the page already has: a published page
     * keeps its address, so the model repeating it is not a change.
     */
    private function isOwnSlug(Page $page, string $slug): bool
    {
        return $page->translations()
            ->withoutGlobalScope(PageTranslation::LIVE_PARENT_SCOPE)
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
     * @return list<string>
     */
    private function activeLocales(): array
    {
        return app(LocalizationConfig::class)->getPublicLocales();
    }
}
