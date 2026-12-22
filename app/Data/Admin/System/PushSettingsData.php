<?php

namespace App\Data\Admin\System;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Browser push on the System page; no key is ever sent.
 */
#[TypeScript]
class PushSettingsData extends Data
{
    public function __construct(
        public readonly bool $enabled,
        public readonly ?string $contactEmail,
        public readonly int $devices,
        public readonly bool $canUpdate,
    ) {}
}
