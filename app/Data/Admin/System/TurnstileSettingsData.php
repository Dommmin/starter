<?php

namespace App\Data\Admin\System;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `turnstile` prop of the System page. The secret key is never sent:
 * `hasSecret` only says whether one is stored; `enabled` whether the
 * public forms ask for the challenge (both keys stored).
 */
#[TypeScript]
class TurnstileSettingsData extends Data
{
    public function __construct(
        public ?string $siteKey,
        public bool $hasSecret,
        public bool $enabled,
        public bool $canUpdate,
    ) {}
}
