<?php

use App\Services\Ops\ClientIdentity;

return [

    /*
    |--------------------------------------------------------------------------
    | Release identifier
    |--------------------------------------------------------------------------
    |
    | Written by the Deployer recipe into each release directory (RELEASE) and
    | captured by `config:cache` per release, so logs of old and new code are
    | distinguishable during a switch. Empty outside deployed releases.
    |
    */

    'release' => ClientIdentity::release(env('APP_RELEASE'), base_path('RELEASE')),

    /*
    |--------------------------------------------------------------------------
    | Client identifier
    |--------------------------------------------------------------------------
    |
    | A short slug (lowercase letters, digits, dashes; max 40) that names this
    | deployment in alert mails, JSON logs and Sentry tags, so alerts of many
    | clients can share one inbox or one Sentry organisation. Anything else is
    | ignored (see ClientIdentity).
    |
    */

    'client_id' => env('OPS_CLIENT_ID'),

    /*
    |--------------------------------------------------------------------------
    | Operator alerts
    |--------------------------------------------------------------------------
    |
    | Critical operational events are always written to the log as `ops.*`
    | entries at level critical. When OPS_ALERT_EMAIL is set, a deduplicated
    | plain-text mail is also sent synchronously (never through the queue that
    | may be the failing component). OPS_ALERT_WEBHOOK_URL adds a Slack (or
    | generic JSON) webhook post for the same alerts, under the same dedupe.
    |
    */

    'alerts' => [
        'mail_to' => env('OPS_ALERT_EMAIL'),
        // Incoming webhook for the same alerts; the URL carries a token, so it is a secret.
        'webhook_url' => env('OPS_ALERT_WEBHOOK_URL'),
        // `slack` (one mrkdwn text) or `json` (event, client, environment, release, context).
        'webhook_format' => env('OPS_ALERT_WEBHOOK_FORMAT', 'slack'),
        'dedupe_minutes' => (int) env('OPS_ALERT_DEDUPE_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Readiness probe (/health/ready)
    |--------------------------------------------------------------------------
    |
    | Database, Redis and storage are critical (503 on failure). Queue
    | (Horizon), scheduler heartbeat and the malware scanner only degrade the
    | status (200), so a worker restart during a deploy does not take the web
    | node out. Per-check details are returned only with a valid
    | X-Health-Token header matching HEALTH_TOKEN.
    |
    */

    'health' => [
        'token' => env('HEALTH_TOKEN'),
        'rate_limit_per_minute' => (int) env('HEALTH_RATE_LIMIT', 60),
        'database_connection' => env('HEALTH_DB_CONNECTION'),
        'redis' => (bool) env('HEALTH_CHECK_REDIS', true),
        'redis_connection' => env('HEALTH_REDIS_CONNECTION', 'default'),
        'storage_disk' => env('HEALTH_STORAGE_DISK', 'local'),
        'horizon' => (bool) env('HEALTH_CHECK_HORIZON', true),
        'scheduler' => (bool) env('HEALTH_CHECK_SCHEDULER', true),
        'scanner' => (bool) env('HEALTH_CHECK_SCANNER', false),
        'scanner_timeout' => (int) env('HEALTH_SCANNER_TIMEOUT', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduler heartbeat
    |--------------------------------------------------------------------------
    |
    | `ops:heartbeat` runs every minute and stores a timestamp in the cache.
    | The readiness probe reports the scheduler as failed when it is older
    | than max_age_seconds. With OPS_HEARTBEAT_PING_URL (a secret, e.g. a
    | Healthchecks.io or Better Stack heartbeat) every run also pings that
    | URL, so an external monitor alerts when the whole server goes silent.
    |
    */

    'heartbeat' => [
        'cache_key' => 'ops:heartbeat:scheduler',
        'max_age_seconds' => (int) env('OPS_HEARTBEAT_MAX_AGE', 180),
        'ping_url' => env('OPS_HEARTBEAT_PING_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup freshness
    |--------------------------------------------------------------------------
    |
    | scripts/backup/backup.sh writes the UTC completion time of the last
    | successful backup to BACKUP_STATUS_FILE. `ops:check-backup` raises a
    | critical alert when it is missing or older than max_age_hours. Without
    | the variable (local development) the check is skipped.
    |
    */

    'backup' => [
        'status_file' => env('BACKUP_STATUS_FILE'),
        'max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security events
    |--------------------------------------------------------------------------
    |
    | SECURITY_PLANNED_UNTIL (ISO 8601) labels events of an announced
    | maintenance window as planned. It never silences an event or an alert.
    |
    */

    'security' => [
        'planned_until' => env('SECURITY_PLANNED_UNTIL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Weekly client report
    |--------------------------------------------------------------------------
    |
    | `ops:weekly-report` mails a short summary of the last seven days (contact
    | messages, newsletter, comments awaiting moderation, 404s, backup and an
    | SEO crawl) to REPORT_EMAIL (comma separated). Without it nothing is sent.
    | The SEO crawl requests the site's own APP_URL; switch it off with
    | REPORT_SEO_AUDIT=false. The mail holds counts and paths, never names or
    | addresses of visitors.
    |
    */

    'report' => [
        'mail_to' => env('REPORT_EMAIL'),
        'seo_audit' => (bool) env('REPORT_SEO_AUDIT', true),
        'seo_audit_max_pages' => (int) env('REPORT_SEO_AUDIT_MAX_PAGES', 100),
    ],

    /*
    |--------------------------------------------------------------------------
    | PageSpeed and llms.txt monitoring
    |--------------------------------------------------------------------------
    |
    | `ops:check-pagespeed` runs Google PageSpeed Insights (mobile and desktop)
    | for PAGESPEED_URLS (comma separated, default the home page of APP_URL),
    | stores score, LCP, CLS, TBT and field INP in `pagespeed_results`, and
    | raises an ops alert when a metric crosses its limit. It also checks that
    | /llms.txt answers 200 with text. The defaults are Google's "good" bounds.
    | PAGESPEED_API_KEY is optional but lifts the anonymous quota. Switch the
    | whole check off with PAGESPEED_ENABLED=false (local development).
    |
    */

    'pagespeed' => [
        'enabled' => (bool) env('PAGESPEED_ENABLED', true),
        'api_key' => env('PAGESPEED_API_KEY'),
        'urls' => env('PAGESPEED_URLS'),
        'timeout' => (int) env('PAGESPEED_TIMEOUT', 90),
        'min_score' => (int) env('PAGESPEED_MIN_SCORE', 80),
        'max_lcp_ms' => (int) env('PAGESPEED_MAX_LCP_MS', 2500),
        'max_cls' => (float) env('PAGESPEED_MAX_CLS', 0.1),
        'max_tbt_ms' => (int) env('PAGESPEED_MAX_TBT_MS', 200),
        'max_inp_ms' => (int) env('PAGESPEED_MAX_INP_MS', 200),
    ],

];
