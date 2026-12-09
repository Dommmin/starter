<?php

namespace App\Data\Admin\Search;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `connection` prop of the statistics screen. The private key is never sent.
 */
#[TypeScript]
class SearchConnectionData extends Data
{
    public function __construct(
        public bool $connected,
        public ?string $siteUrl,
        public ?string $clientEmail,
        public bool $canManage,
        public string $suggestedSiteUrl,
    ) {}
}
