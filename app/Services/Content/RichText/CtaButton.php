<?php

namespace App\Services\Content\RichText;

use Closure;
use Tiptap\Core\Node;

/**
 * Call-to-action button of the closed rich text schema. The markup comes from
 * the `render` option, which escapes the stored label and address.
 */
class CtaButton extends Node
{
    /**
     * @var string
     */
    public static $name = 'ctaButton';

    /**
     * @return array{render: Closure(object): string}
     */
    public function addOptions()
    {
        return [
            'render' => fn (object $attributes): string => '',
        ];
    }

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
            'href' => ['renderHTML' => fn (): null => null],
            'label' => ['renderHTML' => fn (): null => null],
        ];
    }

    /**
     * @param  object  $node
     * @param  array<string, mixed>  $HTMLAttributes
     * @return array{content: string}
     */
    public function renderHTML($node, $HTMLAttributes = [])
    {
        return ['content' => ($this->options['render'])($node->attrs ?? (object) [])];
    }
}
