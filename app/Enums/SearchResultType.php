<?php

namespace App\Enums;

/**
 * Kind of content a public search hit leads to.
 */
enum SearchResultType: string
{
    case Page = 'page';
    case Article = 'article';
    case Project = 'project';
    case Service = 'service';
}
