<?php

use App\Services\Monitoring\SentryEventScrubber;
use App\Services\Ops\ClientIdentity;

/*
| Error tracking in Sentry (or a compatible server such as GlitchTip).
|
| Off until SENTRY_LARAVEL_DSN is set: without a DSN the SDK registers no
| listeners and sends nothing. Per client, one project and one DSN in `.env`.
|
| The starter sends only what is needed to find a bug: the exception, its
| stack trace and the release. Request data, user data, query bindings,
| log lines and AI prompts stay on the server (docs/foundation/10, ADR-023).
| Name the provider in the client's privacy policy; prefer an EU region.
*/
return [

    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),

    // Empty falls back to the RELEASE file written by the deploy, so every event names its release.
    'release' => ClientIdentity::release(env('SENTRY_RELEASE'), base_path('RELEASE')),

    // Empty falls back to APP_ENV.
    'environment' => env('SENTRY_ENVIRONMENT'),

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    // Error tracking only. Performance traces carry queries and URLs and
    // are not wired; do not enable without a decision about their data.
    'traces_sample_rate' => null,
    'profiles_sample_rate' => null,
    'enable_logs' => false,
    'enable_metrics' => false,

    // Never true: it adds IP address, cookies, headers and the signed-in user.
    'send_default_pii' => false,

    // Last gate before sending: removes request, user and breadcrumb data.
    // A static callable (not a closure) so `config:cache` keeps working.
    'before_send' => [SentryEventScrubber::class, 'scrub'],

    'ignore_transactions' => ['/up', '/health/ready'],

    'breadcrumbs' => [
        'logs' => false,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'queue_info' => false,
        'command_info' => false,
        'http_client_requests' => false,
        'notifications' => false,
    ],

    'tracing' => [
        'queue_job_transactions' => false,
        'queue_jobs' => false,
        'sql_queries' => false,
        'sql_bindings' => false,
        'views' => false,
        'livewire' => false,
        'http_client_requests' => false,
        'cache' => false,
        'redis_commands' => false,
        'notifications' => false,
        'missing_routes' => false,
        'default_integrations' => false,
        'gen_ai' => false,
        'gen_ai_invoke_agent' => false,
        'gen_ai_chat' => false,
        'gen_ai_execute_tool' => false,
        'gen_ai_embeddings' => false,
        'gen_ai_evaluate' => false,
    ],

];
