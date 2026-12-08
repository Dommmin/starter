<?php

namespace App\Services\Content;

/**
 * Second level headings of an article body as plain text, for its table of
 * contents. Read from the rendered HTML, so code blocks and markup never
 * leak into a title.
 */
class ArticleHeadings
{
    /** A shorter article needs no table of contents. */
    private const int MINIMUM = 3;

    public function __construct(private readonly MarkdownText $markdown) {}

    /**
     * @return list<string> Empty when the body has fewer than three headings with a title.
     */
    public function of(?string $html, ?string $markdown): array
    {
        $source = filled($markdown) ? $this->markdown->toHtml((string) $markdown) : (string) $html;

        preg_match_all('/<h2\b[^>]*>(.*?)<\/h2>/su', $source, $matches);

        $headings = [];
        foreach ($matches[1] as $inner) {
            $text = html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8');

            // `{#anchor}` sets the id on the screen and is not part of the title.
            $headings[] = trim((string) preg_replace(['/\s*\{#[A-Za-z0-9_-]+\}\s*$/u', '/\s+/u'], ['', ' '], $text));
        }

        // Empty headings keep their place (the screen matches by position)
        // but are not worth a table of contents.
        $titled = array_filter($headings, static fn (string $title): bool => $title !== '');

        return count($titled) < self::MINIMUM ? [] : $headings;
    }
}
