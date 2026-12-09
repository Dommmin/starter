<?php

namespace App\Console\Commands;

use App\Models\PagespeedResult;
use App\Services\Ops\OpsAlerter;
use App\Services\Ops\PageSpeedClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('ops:check-pagespeed')]
#[Description('Record PageSpeed Insights results, check /llms.txt and alert when a metric crosses its limit')]
class CheckPageSpeedCommand extends Command
{
    /** Days of history kept. */
    private const int KEEP_DAYS = 180;

    public function handle(OpsAlerter $alerter, PageSpeedClient $client): int
    {
        if (! (bool) config('ops.pagespeed.enabled')) {
            $this->components->info('PageSpeed monitoring is off (PAGESPEED_ENABLED=false).');

            return self::SUCCESS;
        }

        $failed = ! $this->checkLlmsTxt($alerter);

        foreach ($this->urls() as $url) {
            foreach (['mobile', 'desktop'] as $strategy) {
                $failed = ! $this->checkPage($alerter, $client, $url, $strategy) || $failed;
            }
        }

        PagespeedResult::query()->where('checked_at', '<', now()->subDays(self::KEEP_DAYS))->delete();

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function urls(): array
    {
        $configured = config('ops.pagespeed.urls');
        $urls = is_string($configured) && $configured !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $configured))))
            : [];

        return $urls !== [] ? $urls : [rtrim((string) config('app.url'), '/').'/'];
    }

    private function checkPage(OpsAlerter $alerter, PageSpeedClient $client, string $url, string $strategy): bool
    {
        $result = $client->run($url, $strategy);

        if ($result === null) {
            // A Google outage or quota is not a site problem: log it, do not page anyone.
            $this->components->warn("PageSpeed run failed: {$strategy} {$url}");

            return true;
        }

        PagespeedResult::query()->create([...$result, 'url' => $url, 'strategy' => $strategy, 'checked_at' => now()]);

        $limits = [
            'performance_score' => ['min', (int) config('ops.pagespeed.min_score')],
            'lcp_ms' => ['max', (int) config('ops.pagespeed.max_lcp_ms')],
            'cls' => ['max', (float) config('ops.pagespeed.max_cls')],
            'tbt_ms' => ['max', (int) config('ops.pagespeed.max_tbt_ms')],
            'inp_ms' => ['max', (int) config('ops.pagespeed.max_inp_ms')],
        ];
        $breaches = [];

        foreach ($limits as $metric => [$direction, $limit]) {
            $value = $result[$metric];

            if ($value !== null && ($direction === 'min' ? $value < $limit : $value > $limit)) {
                $breaches[$metric] = $value;
            }
        }

        if ($breaches === []) {
            $this->components->info("OK {$strategy} {$url} (score {$result['performance_score']})");

            return true;
        }

        $alerter->critical('pagespeed.degraded', [
            'url' => $url,
            'strategy' => $strategy,
            ...$breaches,
        ], dedupeKey: $strategy.'|'.$url);
        $this->components->error("Over the limit: {$strategy} {$url} ".json_encode($breaches));

        return false;
    }

    /**
     * llms.txt is the file AI crawlers read first; a missing or non-text answer
     * means the site silently dropped out of AI answers.
     */
    private function checkLlmsTxt(OpsAlerter $alerter): bool
    {
        $url = rtrim((string) config('app.url'), '/').'/llms.txt';

        try {
            $response = Http::timeout((int) config('ops.pagespeed.timeout'))->get($url);
            $problem = match (true) {
                ! $response->successful() => 'status_'.$response->status(),
                ! preg_match('#^text/(plain|markdown)#i', (string) $response->header('Content-Type')) => 'not_text',
                trim($response->body()) === '' => 'empty',
                default => null,
            };
        } catch (Throwable) {
            $problem = 'unreachable';
        }

        if ($problem === null) {
            $this->components->info('OK /llms.txt');

            return true;
        }

        $alerter->critical('llms_txt.unavailable', ['url' => $url, 'problem' => $problem], dedupeKey: 'llms');
        $this->components->error("/llms.txt problem: {$problem}");

        return false;
    }
}
