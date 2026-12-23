<?php

namespace App\Http\Requests\Admin\Articles;

use App\Data\Content\ArticleTranslationInputData;
use App\Enums\MediaStatus;
use App\Enums\PublicationStatus;
use App\Http\Requests\Admin\Pages\PageTranslationRules;
use App\Http\Requests\Admin\SeoFieldRules;
use App\Models\Article;
use App\Models\MediaAsset;
use App\Repositories\Media\MediaAssetRepository;
use App\Rules\MarkdownDocument;
use App\Rules\RichTextDocument;
use App\Services\Content\MarkdownText;
use App\Services\Content\RichTextRenderer;
use App\Services\Localization\LocalizationConfig;
use App\Support\Permissions\OfferedTargets;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validation rules for the article payload shared by the store and update
 * requests: an optional DAM cover, up to MAX_TAGS tags and per-locale
 * `translations`.
 *
 * Every active public locale may be sent as `translations.{locale}`. An empty
 * title means "no translation for this locale" and skips the remaining
 * fields; the default public locale is always required. Article slugs live
 * under `/articles/`, so they only need to be unique per locale.
 */
final class ArticleInputRules
{
    public const int MAX_TAGS = 10;

    public function __construct(
        private readonly LocalizationConfig $config,
        private readonly RichTextRenderer $renderer,
        private readonly MarkdownText $markdown,
        private readonly MediaAssetRepository $media,
    ) {}

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(FormRequest $request, ?int $ignoreArticleId = null): array
    {
        $locales = $this->config->getPublicLocales();
        $default = $this->config->getPublicDefault();

        $current = $ignoreArticleId === null ? null : Article::query()->with('tags')->find($ignoreArticleId);
        $currentTags = $current === null ? [] : array_values($current->tags->modelKeys());

        /** @var array<string, list<mixed>> $rules */
        $rules = [
            'cover_media_id' => [
                'nullable',
                'integer',
                Rule::exists('media_assets', 'id')->where(function (Builder $query): void {
                    $query->where('status', MediaStatus::Clean->value)
                        ->whereIn('mime', MediaAsset::IMAGE_MIMES)
                        ->whereNotNull('variants');
                }),
            ],
            'tag_ids' => ['nullable', 'array', 'list', 'max:'.self::MAX_TAGS],
            'comments_enabled' => ['sometimes', 'boolean'],
            'series_id' => ['sometimes', 'nullable', 'integer', Rule::exists('article_series', 'id')],
            'series_part' => $this->seriesPartRules($request, $ignoreArticleId),
            'tag_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id'), OfferedTargets::tags($request->user(), $currentTags)->rule()],
            'translations' => ['required', 'array:'.implode(',', $locales)],
        ];

        foreach ($locales as $locale) {
            $prefix = "translations.{$locale}";
            $isDefault = $locale === $default;
            $skip = Rule::excludeIf(fn (): bool => blank($request->input("{$prefix}.title")));

            $unique = Rule::unique('article_translations', 'slug')->where('locale', $locale);
            if ($ignoreArticleId !== null) {
                $unique->whereNot('article_id', $ignoreArticleId);
            }

            $rules[$prefix] = [$isDefault ? 'required' : 'nullable', 'array'];
            $rules["{$prefix}.title"] = [$isDefault ? 'required' : 'nullable', 'string', 'max:200'];
            $rules["{$prefix}.slug"] = [
                $skip,
                'required',
                'string',
                'max:200',
                'regex:'.PageTranslationRules::SLUG_PATTERN,
                $unique,
            ];
            $rules["{$prefix}.excerpt"] = [$skip, 'nullable', 'string', 'max:500'];
            $rules["{$prefix}.meta_description"] = [$skip, 'nullable', 'string', 'max:320'];
            $rules += SeoFieldRules::for($prefix, $skip);
            $rules["{$prefix}.body"] = [
                $skip,
                'nullable',
                'array',
                new RichTextDocument($this->renderer),
                $this->onlyOneFormat($request, $prefix, 'body_markdown'),
            ];
            $rules["{$prefix}.body_markdown"] = [
                $skip,
                'nullable',
                'string',
                new MarkdownDocument($this->markdown, $this->media),
                $this->onlyOneFormat($request, $prefix, 'body'),
            ];
            $rules["{$prefix}.status"] = [$skip, 'required', Rule::enum(PublicationStatus::class)];
            $rules["{$prefix}.published_on"] = [$skip, 'nullable', 'date_format:Y-m-d'];
        }

        return $rules;
    }

    /**
     * A part number is required with a series and used once in it; trashed
     * articles free their number. Without a series the number is ignored. An
     * unchanged assignment is not checked again, so an article whose number
     * was reused while it sat in the trash can still be edited.
     *
     * @return list<mixed>
     */
    private function seriesPartRules(FormRequest $request, ?int $ignoreArticleId): array
    {
        $seriesId = $request->input('series_id');

        if (! is_numeric($seriesId)) {
            return ['exclude'];
        }

        $unique = Rule::unique('articles', 'series_part')
            ->where('series_id', (int) $seriesId)
            ->withoutTrashed();

        $range = ['required', 'integer', 'min:1', 'max:999'];

        if ($ignoreArticleId !== null) {
            $part = $request->input('series_part');
            $unchanged = is_numeric($part) && Article::query()
                ->whereKey($ignoreArticleId)
                ->where('series_id', (int) $seriesId)
                ->where('series_part', (int) $part)
                ->exists();

            if ($unchanged) {
                return $range;
            }

            $unique->ignore($ignoreArticleId);
        }

        return [...$range, $unique];
    }

    /**
     * Series assignment, or null when the request does not send `series_id`.
     *
     * @param  array<string, mixed>  $validated
     * @return array{id: int|null, part: int|null}|null
     */
    public function series(array $validated): ?array
    {
        if (! array_key_exists('series_id', $validated)) {
            return null;
        }

        $id = $validated['series_id'];

        return $id === null
            ? ['id' => null, 'part' => null]
            : ['id' => (int) $id, 'part' => (int) $validated['series_part']];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function coverMediaId(array $validated): ?int
    {
        $cover = $validated['cover_media_id'] ?? null;

        return $cover === null ? null : (int) $cover;
    }

    /**
     * Ids of the selected tags, in selection order.
     *
     * @param  array<string, mixed>  $validated
     * @return list<int>
     */
    public function tagIds(array $validated): array
    {
        /** @var list<int|string> $ids */
        $ids = $validated['tag_ids'] ?? [];

        return array_map(intval(...), $ids);
    }

    /**
     * Map validated input to action input, keyed by locale. Locales with an
     * empty title are omitted.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, ArticleTranslationInputData>
     */
    public function toInput(array $validated): array
    {
        /** @var array<string, array<string, mixed>> $translations */
        $translations = $validated['translations'] ?? [];
        $input = [];

        foreach ($this->config->getPublicLocales() as $locale) {
            $translation = $translations[$locale] ?? null;

            if (! is_array($translation) || blank($translation['title'] ?? null)) {
                continue;
            }

            /** @var array<string, mixed>|null $body */
            $body = $translation['body'] ?? null;
            $publishedOn = $translation['published_on'] ?? null;

            $input[$locale] = new ArticleTranslationInputData(
                title: (string) $translation['title'],
                slug: (string) $translation['slug'],
                excerpt: isset($translation['excerpt']) ? (string) $translation['excerpt'] : null,
                metaDescription: isset($translation['meta_description']) ? (string) $translation['meta_description'] : null,
                seoTitle: SeoFieldRules::text($translation['seo_title'] ?? null),
                focusKeyword: SeoFieldRules::text($translation['focus_keyword'] ?? null),
                noindex: (bool) ($translation['noindex'] ?? false),
                ogImageMediaId: isset($translation['og_image_media_id']) ? (int) $translation['og_image_media_id'] : null,
                body: $body,
                bodyMarkdown: $this->markdownBody($translation),
                status: PublicationStatus::from((string) $translation['status']),
                publishedOn: is_string($publishedOn) ? CarbonImmutable::createFromFormat('!Y-m-d', $publishedOn) ?: null : null,
            );
        }

        return $input;
    }

    /**
     * A translation stores at most one body format: markdown or the Tiptap
     * JSON document, never both.
     */
    private function onlyOneFormat(FormRequest $request, string $prefix, string $other): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($request, $prefix, $other): void {
            if (filled($value) && filled($request->input("{$prefix}.{$other}"))) {
                $fail(__('admin.pages.validation.bodyBothFormats'));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $translation
     */
    private function markdownBody(array $translation): ?string
    {
        $markdown = $translation['body_markdown'] ?? null;

        return is_string($markdown) ? $this->markdown->normalize($markdown) : null;
    }

    /**
     * Whether any submitted translation asks to be published.
     */
    public function requestsPublication(FormRequest $request): bool
    {
        $translations = $request->input('translations');

        if (! is_array($translations)) {
            return false;
        }

        foreach ($translations as $translation) {
            if (is_array($translation)
                && ! blank($translation['title'] ?? null)
                && ($translation['status'] ?? null) === PublicationStatus::Published->value) {
                return true;
            }
        }

        return false;
    }
}
