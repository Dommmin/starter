<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

#[Signature('ops:heartbeat')]
#[Description('Record the scheduler heartbeat checked by the readiness probe')]
class RecordSchedulerHeartbeatCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        Cache::forever((string) config('ops.heartbeat.cache_key'), now()->getTimestamp());

        $this->pingMonitor();

        return self::SUCCESS;
    }

    /**
     * Tell an external dead-man monitor that the scheduler is alive. It is the
     * only signal that still arrives when the whole server is down, so a
     * failed ping must never break the heartbeat and its URL (a token) is
     * never logged.
     */
    private function pingMonitor(): void
    {
        $url = config('ops.heartbeat.ping_url');

        if (! is_string($url) || preg_match('#\Ahttps?://#i', $url) !== 1) {
            return;
        }

        try {
            Http::timeout(3)->connectTimeout(3)->get($url);
        } catch (Throwable) {
            // Deliberately silent: the monitor raises the alarm when pings stop.
        }
    }
}
