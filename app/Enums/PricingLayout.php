<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Layout of a `pricing` section. */
#[TypeScript]
enum PricingLayout: string
{
    /** Packages side by side, e.g. subscription plans. */
    case Cards = 'cards';
    /** One row per item with its duration and price in their own columns. */
    case List = 'list';
}
