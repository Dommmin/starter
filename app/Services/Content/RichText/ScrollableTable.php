<?php

namespace App\Services\Content\RichText;

use Tiptap\Nodes\Table;

/**
 * Table of the closed rich text schema, rendered inside a keyboard-focusable
 * `div[data-table]` so a wide table scrolls in its own container instead of
 * widening the page. The serializer supports one level of nesting around the
 * content hole, so rows are direct children of `<table>` (valid HTML; the
 * browser adds the implicit `<tbody>`).
 */
class ScrollableTable extends Table
{
    /**
     * @param  object  $node
     * @param  array<string, mixed>  $HTMLAttributes
     * @return array<int, mixed>
     */
    public function renderHTML($node, $HTMLAttributes = [])
    {
        return [
            'div',
            ['data-table' => 'true', 'tabindex' => '0'],
            ['table', 0],
        ];
    }
}
