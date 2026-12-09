<?php

namespace App\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Articles published on one day.
 */
#[TypeScript]
class PublishingDayData extends Data
{
    /**
     * @param  string  $date  Day in the application time zone, `Y-m-d`.
     */
    public function __construct(
        public string $date,
        public int $count,
    ) {}
}
