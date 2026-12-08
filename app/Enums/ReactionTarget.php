<?php

namespace App\Enums;

/**
 * What can be voted on. Stored as it is in `reactions.reactable_type`, so no
 * global morph map is needed.
 */
enum ReactionTarget: string
{
    case Article = 'article';
    case Comment = 'comment';
}
