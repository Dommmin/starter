<?php

namespace App\Enums;

/**
 * Format of the content stored on a page or article translation.
 */
enum ContentFormat: string
{
    case Tiptap = 'tiptap';
    case Markdown = 'markdown';
}
