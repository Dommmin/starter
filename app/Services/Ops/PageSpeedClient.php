<?php

namespace App\Services\Ops;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Runs Google PageSpeed Insights for one public URL and reduces the answer to
 * the numbers the monitor needs. Returns null when the run fails; the caller
 * decides how loudly to report that.
 */
class PageSpeedClient
{
    private const string ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * @return array{performance_score: int|null, lcp_ms: int|null, cls: float|null, tbt_ms: int|null, inp_ms: int|null}|null
     */
    public function run(string $url, string $strategy): ?array
    {
        $query = ['url' => $url, 'strategy' => $strategy, 'category' => 'performance'];
        $key = config('ops.pagespeed.api_key');

        if (is_string($key) && $key !== '') {
            $query['key'] = $key;
        }

        try {
            $response = Http::timeout((int) config('ops.pagespeed.timeout'))->get(self::ENDPOINT, $query);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $score = $response->json('lighthouseResult.categories.performance.score');
        $audit = fn (string $name): ?float => is_numeric($value = $response->json("lighthouseResult.audits.{$name}.numericValue")) ? (float) $value : null;
        $inp = $response->json('loadingExperience.metrics.INTERACTION_TO_NEXT_PAINT.percentile');

        return [
            'performance_score' => is_numeric($score) ? (int) round($score * 100) : null,
            'lcp_ms' => ($lcp = $audit('largest-contentful-paint')) !== null ? (int) round($lcp) : null,
            'cls' => ($cls = $audit('cumulative-layout-shift')) !== null ? round($cls, 3) : null,
            'tbt_ms' => ($tbt = $audit('total-blocking-time')) !== null ? (int) round($tbt) : null,
            'inp_ms' => is_numeric($inp) ? (int) $inp : null,
        ];
    }
}
