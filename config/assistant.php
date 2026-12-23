<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Admin assistant (docs/foundation/17-ai-admin-assistant-plan.md)
    |--------------------------------------------------------------------------
    |
    | AI suggestions in the admin panel. Disabled unless explicitly enabled
    | and an API key of the default provider (config/ai.php) is set; without
    | them the panel works as before and the assistant endpoints return 404.
    | Suggestions are only proposals: the admin accepts them in the form and
    | saves the record as usual. Prompts are never logged; the audit log keeps
    | the feature, model and token usage.
    |
    */

    'enabled' => (bool) env('AI_FEATURES_ENABLED', false),

    /*
    | Models of the OpenRouter select on the System page that we recommend,
    | model id => key of the short note in `admin.ai.recommendations`. A
    | model that OpenRouter no longer lists is ignored. Review the list when
    | prices or models change (docs/superpowers/plans P4 test, 2026-12-22).
    */
    'openrouter' => [
        'recommended' => [
            'deepseek/deepseek-v4.1-flash-1214' => 'bestValue',
            'openai/gpt-6-luna' => 'fewestTokens',
        ],
    ],

    /*
    | Per-feature switches, keyed by App\Enums\AssistantFeature values.
    | `reply_draft` and `message_classification` send personal data and are
    | off unless enabled.
    | `message_classification` sends the subject and body of contact messages
    | (personal data, sender details redacted) to the AI provider, so it is
    | off unless explicitly enabled (owner approval 2026-11-05).
    */
    'features' => [
        'seo_meta' => (bool) env('AI_FEATURE_SEO_META', true),
        // Manual alt-text suggestion and the automatic one for clean images
        // without alt text (queued, never overwrites a human alt text).
        'media_alt_text' => (bool) env('AI_FEATURE_MEDIA_ALT_TEXT', true),
        'translation' => (bool) env('AI_FEATURE_TRANSLATION', true),
        'text_rewrite' => (bool) env('AI_FEATURE_TEXT_REWRITE', true),
        'faq_generator' => (bool) env('AI_FEATURE_FAQ_GENERATOR', true),
        // Settings of a new theme from a description (owner approval 2026-12-23).
        'theme' => (bool) env('AI_FEATURE_THEME', true),
        // Sends the sender name and message body (personal data) to the AI
        // provider when an admin asks for a draft, so it is opt-in.
        'reply_draft' => (bool) env('AI_FEATURE_REPLY_DRAFT', false),
        'message_classification' => (bool) env('AI_FEATURE_MESSAGE_CLASSIFICATION', false),
        // Chat in the panel: writes only drafts, needs the redis queue.
        'chat' => (bool) env('AI_FEATURE_CHAT', true),
    ],

    /*
    | Chat in the panel (docs/superpowers/plans/2026-12-18-p3-assistant-chat-plan.md).
    | `max_steps` caps the tool calls of one message; `retention_days` is the
    | period after which a conversation with its messages is deleted by
    | assistant:prune-conversations. Only the author sees their conversations.
    */
    'chat' => [
        'max_steps' => 25,
        'retention_days' => (int) env('AI_CHAT_RETENTION_DAYS', 30),
        /*
         * Tokens reserved in the monthly budget before a message is answered
         * (App\Support\Assistant\TokenBudget::reserve) and settled with the
         * tokens the run really used. The reservation is what keeps messages
         * sent at the same moment from spending more than the budget; a run
         * that ends without an answer keeps its reservation.
         */
        'reserve_tokens' => 30_000,
        /*
         * Browser E2E only (AI_CHAT_E2E_FAKE): answers chat messages with a
         * faked model instead of calling a provider. Ignored in production;
         * see App\Providers\AssistantChatE2eFakeProvider.
         */
        'e2e_fake' => (bool) env('AI_CHAT_E2E_FAKE', false),
    ],

    /*
    | Soft monthly limit of input + output tokens of all features together,
    | counted in the cache store (not a billing source of truth). 0 disables
    | the assistant until the next month.
    */
    'monthly_token_budget' => (int) env('AI_MONTHLY_TOKEN_BUDGET', 2_000_000),

    /*
    | Suggestions per user and minute (named rate limiter `assistant`).
    */
    'rate_limit_per_minute' => (int) env('AI_RATE_LIMIT_PER_MINUTE', 20),

    /*
    | Contact message classifications per day across the site. The public
    | form triggers them, so a flood of (spam) messages from many addresses
    | must not use up the monthly budget of the admin features; beyond the
    | limit messages stay unclassified. 0 stops classification.
    */
    'message_classification_daily_limit' => (int) env('AI_MESSAGE_CLASSIFICATION_DAILY_LIMIT', 200),

    /*
    | Lets the System page point an AI provider at a local or private address
    | (also over http), e.g. a local Ollama. Server setting only; keep off on
    | shared or public servers.
    */
    'allow_private_urls' => (bool) env('AI_ALLOW_PRIVATE_URLS', false),

    /*
    | Request timeout in seconds; stays below the PHP-FPM request timeout.
    */
    'timeout' => (int) env('AI_TIMEOUT', 30),

];
