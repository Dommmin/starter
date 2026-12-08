<?php

namespace App\Themes;

/**
 * The default: cool paper, graphite ink and an electric-blue accent. Its
 * values are the tokens of resources/css/app.css, so it overrides nothing.
 */
final class StudioTheme extends Theme
{
    public const string SLUG = 'studio';

    public function slug(): string
    {
        return self::SLUG;
    }

    public function tokens(): array
    {
        return ['light' => [], 'dark' => []];
    }
}
