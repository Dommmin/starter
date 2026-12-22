<?php

/*
| Optional modules of the starter, chosen per deployment (never in the panel).
| A disabled module disappears from the panel and the public site, but its
| tables and data stay, so it can be turned on again.
|
| The core (accounts, roles, audit, media, settings, pages, SEO) cannot be
| turned off. These switches shape a client's package; they are not licence
| protection on a server the client controls.
*/

return [

    'faq' => (bool) env('MODULE_FAQ', true),

    // Off by default: readers need accounts, so it is a per-project decision.
    'comments' => (bool) env('MODULE_COMMENTS', false),

    // Off by default for the same reason as comments.
    'reactions' => (bool) env('MODULE_REACTIONS', false),
    // Own subscriber list. Always shown on the read-only public demo.
    // On other installations, off means the footer only forwards to MailerLite.
    'newsletter' => (bool) env('APP_DEMO', false) || (bool) env('MODULE_NEWSLETTER', false),

    // Materials offered for a sign-up. Works only together with `newsletter`.
    'lead_magnets' => (bool) env('MODULE_LEAD_MAGNETS', false),

    // Public search of pages, articles, projects and services. On by default.
    'search' => (bool) env('MODULE_SEARCH', true),

    // Token API for writing articles from outside the panel, e.g. by an AI
    // agent. Off by default: it is a second way to change content.
    'article_api' => (bool) env('MODULE_ARTICLE_API', false),

    // Sign-in with a Google or GitHub account. Off by default: it needs an
    // OAuth application at each provider and its secrets in `.env`.
    'social_login' => (bool) env('MODULE_SOCIAL_LOGIN', false),

];
