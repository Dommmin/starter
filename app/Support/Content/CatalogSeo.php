<?php

namespace App\Support\Content;

use App\Rules\DamImage;

/**
 * SEO fields shared by the services and projects forms. Every rule is
 * optional: a request without them keeps the stored values.
 */
final class CatalogSeo
{
    /** Per-language texts, kept on the record and on each translation. */
    public const array TEXT_FIELDS = ['seo_title', 'seo_description'];

    /**
     * Rules of the default-language fields and the shared sharing image.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(): array
    {
        return [
            ...self::languageRules(),
            'og_image_media_id' => ['sometimes', 'nullable', 'integer', new DamImage],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function languageRules(): array
    {
        return [
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:70'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:160'],
            'noindex' => ['sometimes', 'boolean'],
        ];
    }
}
