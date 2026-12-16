<?php

namespace Database\Seeders\Demo;

/**
 * Nodes of the editor's rich text JSON used by the demo sets.
 */
final class RichText
{
    /**
     * @param  array<string, mixed>|null  ...$nodes  A null (e.g. a missing image) is left out.
     * @return array<string, mixed>
     */
    public static function doc(?array ...$nodes): array
    {
        return ['type' => 'doc', 'content' => array_values(array_filter($nodes, fn (?array $node): bool => $node !== null))];
    }

    /**
     * @return array<string, mixed>
     */
    public static function paragraph(string $text): array
    {
        return ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function heading(string $text, int $level = 2): array
    {
        return ['type' => 'heading', 'attrs' => ['level' => $level], 'content' => [['type' => 'text', 'text' => $text]]];
    }

    /**
     * Two columns: the name of a parameter and its value.
     *
     * @param  array<string, string>  $rows
     * @return array<string, mixed>
     */
    public static function parameters(array $rows): array
    {
        $content = [];
        foreach ($rows as $name => $value) {
            $content[] = ['type' => 'tableRow', 'content' => [
                ['type' => 'tableHeader', 'content' => [self::paragraph($name)]],
                ['type' => 'tableCell', 'content' => [self::paragraph($value)]],
            ]];
        }

        return ['type' => 'table', 'content' => $content];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function image(?int $mediaId, string $alt, ?string $caption = null): ?array
    {
        return $mediaId === null ? null : ['type' => 'image', 'attrs' => [
            'mediaId' => $mediaId,
            'alt' => $alt,
            ...($caption === null ? [] : ['caption' => $caption]),
        ]];
    }
}
