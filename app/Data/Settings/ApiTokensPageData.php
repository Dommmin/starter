<?php

namespace App\Data\Settings;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class ApiTokensPageData extends Data
{
    /**
     * @param  list<ApiTokenData>  $tokens
     * @param  bool  $canIssue  False until the account meets the sign-in requirements.
     */
    public function __construct(
        public array $tokens,
        public bool $canIssue,
        public bool $canPublish,
        public string $endpoint,
    ) {}
}
