<?php

namespace App\Data\Content;

use App\Enums\PublicationStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\Hidden;

/**
 * Validated input for one page translation, passed from the FormRequest to
 * the page actions. Validation rules live only in the FormRequest.
 */
#[Hidden]
class PageTranslationInputData extends Data
{
    /**
     * @param  array<string, mixed>|null  $body  Tiptap JSON document.
     * @param  string|null  $bodyMarkdown  Markdown body; at most one of the two bodies holds content.
     */
    public function __construct(
        public string $title,
        public string $slug,
        public ?string $metaDescription,
        public ?array $body,
        public ?string $bodyMarkdown,
        public PublicationStatus $status,
        public ?string $seoTitle = null,
        public ?string $focusKeyword = null,
        public bool $noindex = false,
        public ?int $ogImageMediaId = null,
    ) {}
}
