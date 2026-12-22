<?php

namespace App\Data\Admin\System;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `sms` prop of the System page. The token is never sent: `hasToken` only
 * says whether one is stored; `live` whether messages really go to SMSAPI
 * (otherwise they are captured as e-mails).
 */
#[TypeScript]
class SmsSettingsData extends Data
{
    public function __construct(
        public ?string $senderName,
        public bool $hasToken,
        public bool $live,
        public bool $canUpdate,
    ) {}
}
