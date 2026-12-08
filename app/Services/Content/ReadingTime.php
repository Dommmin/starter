<?php

namespace App\Services\Content;

/**
 * Estimated reading time of an article body, counted from its words.
 */
class ReadingTime
{
    private const int WORDS_PER_MINUTE = 200;

    /**
     * Whole minutes rounded up, never less than one. Markup and link
     * addresses are not words.
     */
    public function minutes(?string $html, ?string $markdown): int
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', $html ?? '')), ENT_QUOTES | ENT_HTML5);
        $text .= ' '.preg_replace(['/\]\([^)]*\)/u', '/https?:\/\/\S+/u', '/<[^>]*>/u'], [']', ' ', ' '], $markdown ?? '');

        $words = (int) preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'’_-]*/u', $text);

        return max(1, (int) ceil($words / self::WORDS_PER_MINUTE));
    }
}
