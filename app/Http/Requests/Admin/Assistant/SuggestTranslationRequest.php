<?php

namespace App\Http\Requests\Admin\Assistant;

use App\Enums\AssistantFeature;
use App\Enums\ContentFormat;
use App\Models\Article;
use App\Models\Page;
use App\Rules\RichTextDocument;
use App\Services\Content\MarkdownText;
use App\Services\Content\RichText\TextSegments;
use App\Services\Content\RichTextRenderer;
use App\Services\Localization\LocalizationConfig;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Unsaved source language version of a page or article to translate into
 * another site language. 404 while the feature is unavailable; only users
 * who may create that content type may ask.
 *
 * The body arrives either as a rich text document or as markdown. Only the
 * texts of that format are sent to the model and put back into the
 * unchanged source, so the structure of the body survives the translation.
 *
 * The translation runs synchronously within the assistant timeout, so the
 * text to translate is capped at {@see self::TEXT_MAX} characters.
 */
class SuggestTranslationRequest extends FormRequest
{
    /**
     * Characters of all translated texts together (title, excerpt, meta
     * description and body text). The answer is about as long as the input,
     * and longer texts would not fit the request timeout of the cheap model.
     */
    public const int TEXT_MAX = 10_000;

    /**
     * @var array<string, class-string<Model>>
     */
    private const array SUBJECTS = [
        'article' => Article::class,
        'page' => Page::class,
    ];

    /**
     * Texts of the source body, kept between the calls of the request.
     *
     * @var list<string>|null
     */
    private ?array $sourceSegments = null;

    public function authorize(): bool
    {
        abort_unless(AssistantFeature::Translation->isAvailable(), 404);

        $subject = self::SUBJECTS[$this->string('subject')->toString()] ?? null;

        return $subject !== null && $this->user()?->can('create', $subject) === true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(LocalizationConfig $localization, RichTextRenderer $renderer): array
    {
        $locales = $localization->getPublicLocales();

        return [
            'subject' => ['required', 'string', Rule::in(array_keys(self::SUBJECTS))],
            'source_locale' => ['required', 'string', Rule::in($locales)],
            'target_locale' => ['required', 'string', Rule::in($locales), 'different:source_locale'],
            'title' => ['required', 'string', 'max:200'],
            'excerpt' => ['exclude_unless:subject,article', 'nullable', 'string', 'max:500'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'body' => ['nullable', 'array', new RichTextDocument($renderer)],
            'body_markdown' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => __('admin.assistant.translation.missingSourceTitle'),
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $texts = [...array_values($this->texts()), ...$this->segments()];
                $length = array_sum(array_map(mb_strlen(...), $texts));

                if ($length > self::TEXT_MAX) {
                    $validator->errors()->add('source', __('admin.assistant.translation.tooLong', [
                        'max' => self::TEXT_MAX,
                    ]));
                }
            },
        ];
    }

    /**
     * Unsaved instance of the content type, the audit subject of the suggestion.
     */
    public function subject(): Model
    {
        $class = self::SUBJECTS[$this->string('subject')->toString()];

        return new $class;
    }

    /**
     * Non-empty plain text fields of the source, keyed by request field.
     *
     * @return array<string, string>
     */
    public function texts(): array
    {
        $fields = $this->string('subject')->toString() === 'article'
            ? ['title', 'excerpt', 'meta_description']
            : ['title', 'meta_description'];

        $texts = [];

        foreach ($fields as $field) {
            $value = $this->string($field)->trim()->toString();

            if ($value !== '') {
                $texts[$field] = $value;
            }
        }

        return $texts;
    }

    /**
     * Source body document, or null when it has no text to translate.
     *
     * @return array<string, mixed>|null
     */
    public function body(): ?array
    {
        $body = $this->input('body');

        if (! is_array($body)) {
            return null;
        }

        /** @var array<string, mixed> $body */
        return $this->hasText() ? $body : null;
    }

    /**
     * Source body as markdown, or null when it has no text to translate.
     */
    public function bodyMarkdown(): ?string
    {
        $markdown = $this->input('body_markdown');

        if (! is_string($markdown)) {
            return null;
        }

        return $this->hasText() ? $markdown : null;
    }

    /**
     * Format of the source body: markdown when the request carries a
     * markdown body, otherwise the Tiptap document.
     */
    public function contentFormat(): ContentFormat
    {
        return is_string($this->input('body_markdown'))
            ? ContentFormat::Markdown
            : ContentFormat::Tiptap;
    }

    /**
     * Texts of the source body in the format of the source: the text nodes
     * of the rich text document or of the markdown AST. The model sees
     * these texts and nothing else, so the structure stays untouched.
     *
     * @return list<string>
     */
    public function segments(): array
    {
        return $this->hasText() ? $this->sourceSegments() : [];
    }

    /**
     * @return list<string>
     */
    private function sourceSegments(): array
    {
        if ($this->sourceSegments !== null) {
            return $this->sourceSegments;
        }

        if ($this->contentFormat() === ContentFormat::Markdown) {
            $markdown = $this->input('body_markdown');

            $this->sourceSegments = is_string($markdown)
                ? app(MarkdownText::class)->segments($markdown)
                : [];

            return $this->sourceSegments;
        }

        $body = $this->input('body');

        $this->sourceSegments = is_array($body)
            ? app(TextSegments::class)->extract($body)
            : [];

        return $this->sourceSegments;
    }

    /**
     * Whether the source body holds text to translate at all.
     */
    private function hasText(): bool
    {
        foreach ($this->sourceSegments() as $segment) {
            if (trim($segment) !== '') {
                return true;
            }
        }

        return false;
    }
}
