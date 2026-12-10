<?php

namespace App\Services\Content\RichText;

use Tiptap\Core\Node;

/**
 * Grid of DAM images of the closed rich text schema.
 */
class Gallery extends Node
{
    /**
     * @var string
     */
    public static $name = 'gallery';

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
     * @param  object  $node
     * @param  array<string, mixed>  $HTMLAttributes
     * @return array<int, mixed>
     */
    public function renderHTML($node, $HTMLAttributes = [])
    {
        return ['div', ['data-gallery' => 'true'], 0];
    }
}
