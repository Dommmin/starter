<?php

use App\Services\ResponseCache\CspNonceReplacer;
use App\Services\ResponseCache\FormTokenReplacer;
use App\Services\ResponseCache\PublicPageCacheProfile;
use Spatie\ResponseCache\Hasher\DefaultHasher;
use Spatie\ResponseCache\Replacers\CsrfTokenReplacer;
use Spatie\ResponseCache\Serializers\JsonSerializer;

/*
| Full-page cache of public pages for guests (spatie/laravel-responsecache).
| What may be cached is decided by PublicPageCacheProfile.
*/
return [
    // On in production unless switched off; off while developing.
    'enabled' => env('RESPONSE_CACHE_ENABLED', env('APP_ENV') === 'production'),

    'cache' => [
        // A store of its own: clearing it empties the whole store.
        'store' => 'responses',

        'lifetime_in_seconds' => (int) env('RESPONSE_CACHE_LIFETIME', 3600),

        'tag' => '',
    ],

    'minimum_requests' => [
        'count' => 1,
        'lifetime_in_seconds' => 86400,
        'store' => null,
    ],

    'bypass' => [
        'header_name' => null,
        'header_value' => null,
    ],

    'debug' => [
        'enabled' => env('APP_DEBUG', false),
        'cache_time_header_name' => 'X-Cache-Time',
        'cache_status_header_name' => 'X-Cache-Status',
        'cache_age_header_name' => 'X-Cache-Age',
        'cache_key_header_name' => 'X-Cache-Key',
    ],

    // Tracking parameters are part of the page data, so they are not ignored.
    'ignored_query_parameters' => [],

    // Only full documents are stored; Inertia visits always reach the app.
    'excluded_request_headers' => ['X-Inertia'],

    'cache_profile' => PublicPageCacheProfile::class,

    'hasher' => DefaultHasher::class,

    'serializer' => JsonSerializer::class,

    'replacers' => [
        CsrfTokenReplacer::class,
        CspNonceReplacer::class,
        FormTokenReplacer::class,
    ],
];
