<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Why the Search Console report could not be read: Google refused the key,
 * the account may not read the property, or Google did not answer.
 */
#[TypeScript]
enum SearchReportError: string
{
    case Credentials = 'credentials';
    case Access = 'access';
    case Unavailable = 'unavailable';
}
