<?php

namespace App\Support\Content;

use App\Rules\RichTextDocument;
use App\Services\Content\RichTextRenderer;

/**
 * The optional rich text body shared by services and projects and by their
 * other-language versions.
 */
class CatalogBody
{
    /**
     * @return list<mixed>
     */
    public static function rules(): array
    {
        return ['nullable', 'array', new RichTextDocument(app(RichTextRenderer::class))];
    }

    /**
     * Reduce a rich text body to the closed schema before it is stored
     * (validation already rejected unknown nodes and unsafe links).
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function sanitize(array $values): array
    {
        if (is_array($values['body'] ?? null)) {
            $values['body'] = app(RichTextRenderer::class)->sanitize($values['body']);
        }

        return $values;
    }
}
