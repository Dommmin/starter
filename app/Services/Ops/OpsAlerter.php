<?php

namespace App\Services\Ops;

use App\Mail\OpsAlertMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Operator alerts without an external SaaS (open question Q7). Every alert
 * is a critical `ops.*` log entry (JSON log / journal, picked up by the host
 * monitor). With recipients set (the panel, else OPS_ALERT_EMAIL), a deduplicated plain-text mail is sent
 * synchronously: the queue may be the failing component. With
 * OPS_ALERT_WEBHOOK_URL set, the same alert is posted to that webhook (Slack
 * by default), under the same deduplication. A failed mail or webhook never
 * throws and never re-enters the alerter (no logging loop); the webhook URL
 * carries a token and is never logged.
 *
 * Context must stay PII-free: class names, queue names, counters, ages.
 */
class OpsAlerter
{
    public function __construct(private readonly OpsRecipients $recipients) {}

    /**
     * @param  array<string, scalar|null>  $context
     */
    public function critical(string $event, array $context = [], ?string $dedupeKey = null): void
    {
        $event = 'ops.'.$event;

        Log::critical($event, $context);

        $recipients = $this->recipients->alerts();
        $webhook = config('ops.alerts.webhook_url');
        $hasMail = $recipients !== [];
        $hasWebhook = is_string($webhook) && $webhook !== '';

        if (! $hasMail && ! $hasWebhook) {
            return;
        }

        try {
            $ttl = now()->addMinutes(max(1, (int) config('ops.alerts.dedupe_minutes')));

            if (! Cache::add('ops:alert:'.sha1($event.'|'.($dedupeKey ?? '')), true, $ttl)) {
                return;
            }
        } catch (Throwable $exception) {
            Log::warning('ops.alert_dedupe_failed', [
                'alert' => $event,
                'exception' => $exception::class,
            ]);

            return;
        }

        if ($hasMail) {
            $this->sendMail($recipients, $event, $context);
        }

        if ($hasWebhook) {
            $this->sendWebhook($webhook, $event, $context);
        }
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string, scalar|null>  $context
     */
    private function sendMail(array $recipients, string $event, array $context): void
    {
        try {
            Mail::to($recipients)->send(new OpsAlertMail(
                event: $event,
                context: $context,
                environment: (string) config('app.env'),
                release: config('ops.release'),
            ));
        } catch (Throwable $exception) {
            Log::warning('ops.alert_mail_failed', [
                'alert' => $event,
                'exception' => $exception::class,
            ]);
        }
    }

    /**
     * One synchronous post with a short timeout and no retries: Slack allows
     * about one message per second per webhook, and the dedupe above is the
     * only throttle needed. Only the status code or the exception class is
     * logged; both the URL and an exception message could carry the token.
     *
     * @param  array<string, scalar|null>  $context
     */
    private function sendWebhook(string $url, string $event, array $context): void
    {
        $client = ClientIdentity::id();
        $environment = (string) config('app.env');
        $release = config('ops.release');

        $payload = config('ops.alerts.webhook_format') === 'json'
            ? ['event' => $event, 'client' => $client, 'environment' => $environment, 'release' => $release, 'context' => $context]
            : SlackAlertFormatter::payload($event, $context, $client ?? (string) config('app.name'), $environment, $release);

        try {
            $response = Http::timeout(3)->connectTimeout(3)->post($url, $payload);

            if ($response->failed()) {
                Log::warning('ops.alert_webhook_failed', [
                    'alert' => $event,
                    'status' => $response->status(),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('ops.alert_webhook_failed', [
                'alert' => $event,
                'exception' => $exception::class,
            ]);
        }
    }
}
