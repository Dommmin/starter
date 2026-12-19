<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum NewsletterDelivery: string
{
    case App = 'app';
    case Ses = 'ses';
}
