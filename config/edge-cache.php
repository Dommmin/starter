<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Edge cache of public HTML
    |--------------------------------------------------------------------------
    |
    | While enabled, App\Http\Middleware\EdgeCacheable marks the HTML of
    | guests on the routes below as cacheable by Cloudflare and serves those
    | requests without a session or cookies. Every other response keeps the
    | `no-cache, private` of Laravel. Design and rollout order:
    | docs/superpowers/specs/2026-12-10-edge-cache-html-design.md.
    |
    | Keep it off until the public HTML no longer depends on the visitor and
    | the policy of cached pages uses hashes instead of a nonce (stage 2 of
    | the design); a cached page repeats its nonce for the whole TTL.
    |
    */

    'enabled' => (bool) env('EDGE_CACHE_ENABLED', false),

    /*
    | Seconds Cloudflare keeps a page (`Cloudflare-CDN-Cache-Control`). Also
    | the longest delay of a scheduled publication for guests.
    */

    'ttl' => (int) env('EDGE_CACHE_TTL', 600),

    /*
    | Route names whose HTML is the same for every guest. The `localized.`
    | prefix of extra public locales is removed before the comparison.
    */

    'routes' => [
        'home',
        'pages.show',
        'articles.index',
        'articles.show',
        'services.index',
        'services.show',
        'projects.index',
        'projects.show',
    ],

    /*
    | Cookies that change the server-rendered HTML. A request carrying one
    | is never cacheable; the session and `remember_*` cookies always count.
    | Stage 2 of the design moves these two to the browser and empties the list.
    */

    'bypass_cookies' => [
        'appearance',
        'cookie_consent',
    ],

];
