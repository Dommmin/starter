<?php

namespace App\Http\Requests\Api;

use App\Enums\ApiAbility;
use App\Enums\PublicationStatus;
use App\Http\Requests\Admin\Articles\ArticleInputRules;
use App\Models\Article;
use App\Models\ArticleSeries;
use App\Models\ArticleTranslation;
use App\Models\Tag;
use App\Models\User;
use App\Services\Localization\LocalizationConfig;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;

/**
 * One article sent as markdown files, one per locale (`pl`, `en`), each with a
 * YAML header. The files are turned into the payload of the panel form, so the
 * same ArticleInputRules apply. The article is matched by locale and slug; a
 * header key that is left out keeps the current value.
 */
class ArticleFilesRequest extends FormRequest
{
    private const int MAX_KILOBYTES = 512;

    private const array TEXT_KEYS = ['title', 'slug', 'excerpt', 'meta_description', 'status', 'published_on'];

    private const array PANEL_ONLY_KEYS = ['seo_title', 'focus_keyword', 'noindex', 'og_image_media_id'];

    private ?Article $article = null;

    /** @var array<string, mixed> Header keys shared by the locales; the default locale wins. */
    private array $shared = [];

    /** @var list<string> Locales whose header is not valid YAML or nests values. */
    private array $broken = [];

    /**
     * The account needs the panel permission and the token the matching
     * ability. Publishing also covers changing a scheduled article: what a
     * draft token writes there would go public without anyone reading it.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User || ! $user->canUseContentApi()) {
            return false;
        }

        $allowed = $this->article === null
            ? $user->can('create', Article::class)
            : $user->can('update', $this->article);

        if (! $allowed || ($this->newTagNames() !== [] && ! $user->can('create', Tag::class))) {
            return false;
        }

        return ! $this->touchesPublication()
            || ($user->can('publish', Article::class) && $user->tokenCan(ApiAbility::ArticlesPublish->value));
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = app(ArticleInputRules::class)->rules($this, $this->article?->id);
        unset($rules['cover_media_id'], $rules['tag_ids'], $rules['tag_ids.*'], $rules['comments_enabled']);

        foreach (app(LocalizationConfig::class)->getPublicLocales() as $locale) {
            $default = $locale === app(LocalizationConfig::class)->getPublicDefault();
            $rules[$locale] = [$default ? 'required' : 'nullable', 'file', 'max:'.self::MAX_KILOBYTES];
        }

        $rules['tags'] = ['nullable', 'array', 'list', 'max:'.ArticleInputRules::MAX_TAGS];
        $rules['tags.*'] = ['string', 'max:50', 'distinct:ignore_case'];
        $rules['series'] = ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->input('series_id') === null) {
                $fail('validation.exists')->translate();
            }
        }];

        return $rules;
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ($this->broken as $locale) {
                $validator->errors()->add($locale, __('validation.regex', ['attribute' => "{$locale}: YAML"]));
            }
        }];
    }

    public function article(): ?Article
    {
        return $this->article;
    }

    /**
     * @return list<string>|null Null when the files do not set tags.
     */
    public function tagNames(): ?array
    {
        return isset($this->shared['tags']) ? array_values((array) $this->validated('tags')) : null;
    }

    /**
     * @return array{id: int|null, part: int|null}|null
     */
    public function series(): ?array
    {
        return isset($this->shared['series'])
            ? app(ArticleInputRules::class)->series($this->validated())
            : null;
    }

    protected function prepareForValidation(): void
    {
        $config = app(LocalizationConfig::class);
        $default = $config->getPublicDefault();
        $translations = [];

        foreach ($config->getPublicLocales() as $locale) {
            $file = $this->file($locale);

            if (! $file instanceof UploadedFile || ! $file->isValid() || $file->getSize() > self::MAX_KILOBYTES * 1024) {
                continue;
            }

            try {
                $parsed = (new FrontMatterParser(new SymfonyYamlFrontMatterParser))->parse((string) $file->get());
            } catch (InvalidFrontMatterException) {
                $this->broken[] = $locale;

                continue;
            }

            $header = (array) $parsed->getFrontMatter();

            if (! $this->isFlat($header)) {
                $this->broken[] = $locale;

                continue;
            }

            // YAML reads an unquoted date as a timestamp.
            if (is_int($header['published_on'] ?? null)) {
                $header['published_on'] = gmdate('Y-m-d', $header['published_on']);
            }

            $translations[$locale] = [
                ...array_intersect_key($header, array_flip(self::TEXT_KEYS)),
                'body_markdown' => trim($parsed->getContent()),
            ];

            $shared = array_intersect_key($header, array_flip(['tags', 'series', 'series_part']));
            $this->shared = $locale === $default ? [...$this->shared, ...$shared] : [...$shared, ...$this->shared];
        }

        $this->article = $this->matchArticle($translations);

        foreach ($translations as $locale => $translation) {
            $current = $this->article?->translations->firstWhere('locale', $locale);

            $translations[$locale] += $current instanceof ArticleTranslation ? [
                'excerpt' => $current->excerpt,
                'meta_description' => $current->meta_description,
                'status' => $current->status->value,
                ...$current->only(self::PANEL_ONLY_KEYS),
            ] : ['status' => PublicationStatus::Draft->value];
        }

        $this->merge(['translations' => $translations, ...$this->shared]);

        if (is_string($this->shared['series'] ?? null)) {
            $name = $this->shared['series'];
            $this->merge(['series_id' => ArticleSeries::query()->get()
                ->first(fn (ArticleSeries $series): bool => in_array($name, (array) $series->name, true))?->id]);
        }
    }

    /**
     * Every header value the request reads is a scalar, and `tags` a flat
     * list. A few bytes of nested YAML aliases would otherwise expand into
     * millions of values during validation.
     *
     * @param  array<mixed>  $header
     */
    private function isFlat(array $header): bool
    {
        foreach (array_intersect_key($header, array_flip([...self::TEXT_KEYS, 'tags', 'series', 'series_part'])) as $key => $value) {
            foreach ($key === 'tags' && is_array($value) ? $value : [$value] as $item) {
                if (is_array($item)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  array<string, array<string, mixed>>  $translations
     */
    private function matchArticle(array $translations): ?Article
    {
        foreach ($translations as $locale => $translation) {
            $slug = $translation['slug'] ?? null;

            if (! is_string($slug)) {
                continue;
            }

            $article = Article::query()
                ->whereHas('translations', fn ($query) => $query
                    ->where('locale', $locale)
                    ->where('slug', $slug))
                ->with('translations')
                ->first();

            if ($article !== null) {
                return $article;
            }
        }

        return null;
    }

    private function touchesPublication(): bool
    {
        return collect((array) $this->input('translations'))->contains('status', PublicationStatus::Published->value)
            || $this->article?->translations->contains(fn (ArticleTranslation $translation): bool => $translation->isPublished()) === true;
    }

    /**
     * @return list<string>
     */
    private function newTagNames(): array
    {
        $names = array_filter((array) ($this->shared['tags'] ?? []), is_string(...));
        $known = Tag::query()->whereIn('slug', array_map(Str::slug(...), $names))->pluck('slug')->all();

        return array_values(array_filter($names, fn (string $name): bool => ! in_array(Str::slug($name), $known, true)));
    }
}
