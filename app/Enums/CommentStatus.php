<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Moderation state of a comment. A deleted comment is not a status: it is a
 * row with `deleted_at` that only holds its replies together.
 */
#[TypeScript]
enum CommentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Hidden = 'hidden';
}
