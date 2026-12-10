<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Hours a new contact message may wait before the owner is reminded about it;
 * chosen in the site settings.
 */
#[TypeScript]
enum LeadReminderDelay: int
{
    case Off = 0;
    case Day = 24;
    case TwoDays = 48;
    case ThreeDays = 72;
}
