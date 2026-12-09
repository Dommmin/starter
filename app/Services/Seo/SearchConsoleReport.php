<?php

namespace App\Services\Seo;

use App\Data\Admin\Search\SearchReportData;
use App\Data\Admin\Search\SearchRowData;
use App\Models\SearchConsoleSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Clicks and impressions of the last 28 complete days (Google publishes data
 * with a delay of up to three days). Successful reports are cached for six
 * hours as plain arrays; failures are not, so a fixed setting shows at once.
 *
 * @phpstan-type Row array{key: string, clicks: int, impressions: int, ctr: float, position: float}
 * @phpstan-type Report array{from: string, to: string, totals: list<Row>, queries: list<Row>, pages: list<Row>}
 */
class SearchConsoleReport
{
    private const int DAYS = 28;

    private const int DELAY_DAYS = 3;

    private const int ROWS = 25;

    public function __construct(private readonly SearchConsoleClient $client) {}

    public function build(SearchConsoleSetting $setting): SearchReportData
    {
        try {
            $report = $this->cached($setting);
        } catch (SearchConsoleException $exception) {
            return SearchReportData::failed($exception->reason);
        }

        $totals = $report['totals'][0] ?? null;

        return new SearchReportData(
            error: null,
            from: $report['from'],
            to: $report['to'],
            clicks: $totals['clicks'] ?? 0,
            impressions: $totals['impressions'] ?? 0,
            ctr: $totals['ctr'] ?? 0.0,
            position: $totals['position'] ?? 0.0,
            queries: array_map(fn (array $row): SearchRowData => new SearchRowData(...$row), $report['queries']),
            pages: array_map(fn (array $row): SearchRowData => new SearchRowData(...$row), $report['pages']),
        );
    }

    /**
     * @return Report
     *
     * @throws SearchConsoleException
     */
    private function cached(SearchConsoleSetting $setting): array
    {
        $to = now()->subDays(self::DELAY_DAYS)->toDateString();
        $from = now()->subDays(self::DELAY_DAYS + self::DAYS - 1)->toDateString();
        $version = sha1($setting->site_url.'|'.$setting->client_email.'|'.$setting->updated_at?->getTimestamp());

        return Cache::remember("search-console:v1:{$version}:{$to}", now()->addHours(6), function () use ($setting, $from, $to): array {
            $token = $this->client->token($setting);
            $range = ['startDate' => $from, 'endDate' => $to];

            return [
                'from' => $from,
                'to' => $to,
                'totals' => $this->client->rows($setting, $token, $range),
                'queries' => $this->client->rows($setting, $token, [...$range, 'dimensions' => ['query'], 'rowLimit' => self::ROWS]),
                'pages' => $this->client->rows($setting, $token, [...$range, 'dimensions' => ['page'], 'rowLimit' => self::ROWS]),
            ];
        });
    }
}
