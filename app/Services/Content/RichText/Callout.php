<?php

namespace App\Services\Content\RichText;

use Tiptap\Core\Node;

/**
 * Highlighted box of the closed rich text schema, rendered as
 * `div[data-callout]` with a closed tone.
 */
class Callout extends Node
{
    /**
     * @var string
     */
    public static $name = 'callout';

    /**
     * Rendering only; HTML is never parsed back into documents.
     *
     * @return list<array<string, mixed>>
     */
    public function parseHTML()
    {
        return [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function addAttributes()
    {
        return [
            'tone' => ['renderHTML' => fn (): null => null],
        ];
    }

    /**
     * @param  object  $node
     * @param  array<string, mixed>  $HTMLAttributes
     * @return array<int, mixed>
     */
    public function renderHTML($node, $HTMLAttributes = [])
    {
        return ['div', ['data-callout' => $node->attrs->tone ?? 'info'], 0];
    }
}
