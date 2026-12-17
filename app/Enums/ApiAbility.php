<?php

namespace App\Enums;

/**
 * Closed set of things an API token may do. The account behind the token
 * still needs the matching panel permission.
 */
enum ApiAbility: string
{
    case ArticlesWrite = 'articles:write';
    case ArticlesPublish = 'articles:publish';
}
