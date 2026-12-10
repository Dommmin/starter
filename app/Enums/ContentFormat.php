<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Format of the content stored on a page or article translation.
 */
#[TypeScript]
enum ContentFormat: string
{
    case Tiptap = 'tiptap';
    case Markdown = 'markdown';
}
