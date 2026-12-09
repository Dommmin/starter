<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One PageSpeed Insights run of a public URL: lab score and Core Web Vitals.
 * `inp_ms` is the 75th percentile of real users (Chrome UX Report) and is
 * empty for pages without enough traffic.
 *
 * @property int $id
 * @property string $url
 * @property string $strategy
 * @property int|null $performance_score
 * @property int|null $lcp_ms
 * @property string|null $cls
 * @property int|null $tbt_ms
 * @property int|null $inp_ms
 * @property CarbonImmutable $checked_at
 */
#[Fillable(['url', 'strategy', 'performance_score', 'lcp_ms', 'cls', 'tbt_ms', 'inp_ms', 'checked_at'])]
class PagespeedResult extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['checked_at' => 'immutable_datetime'];
    }
}
