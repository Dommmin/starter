<?php

namespace App\Data\Admin\Dashboard;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One widget of the dashboard layout as the user sees it.
 */
#[TypeScript]
class DashboardWidgetData extends Data
{
    /**
     * @param  string  $id  A `DashboardWidget` value.
     * @param  int|null  $range  Days shown by a chart widget; null for widgets without the option.
     * @param  list<int>  $ranges  Ranges the widget offers; empty when it has none.
     */
    public function __construct(
        public string $id,
        public bool $visible,
        public ?int $range,
        public array $ranges,
    ) {}
}
