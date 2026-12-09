<?php

namespace App\Services\Seo;

use App\Enums\SearchReportError;
use RuntimeException;

class SearchConsoleException extends RuntimeException
{
    public function __construct(public readonly SearchReportError $reason)
    {
        parent::__construct("Search Console request failed: {$reason->value}");
    }
}
