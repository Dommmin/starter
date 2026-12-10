<?php

namespace App\Services\Content\RichText;

use Closure;
use Tiptap\Core\Node;

/**
 * YouTube or Vimeo video of the closed rich text schema. Only the provider and
 * the validated id are stored; the markup comes from the `render` option and
 * the public page swaps it for the click-to-load player.
 */
class Video extends Node
{
    /**
     * @var string
     */
    public static $name = 'video';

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
            'provider' => ['renderHTML' => fn (): null => null],
            'videoId' => ['renderHTML' => fn (): null => null],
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
