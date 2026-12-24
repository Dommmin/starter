<?php

namespace App\Enums;

use App\Support\Assistant\AiCredentials;

/**
 * Closed set of admin assistant features; values are the keys of
 * `assistant.features`.
 */
enum AssistantFeature: string
{
    case SeoMeta = 'seo_meta';
    case MediaAltText = 'media_alt_text';
    case Translation = 'translation';
    case TextRewrite = 'text_rewrite';
    case MessageClassification = 'message_classification';
    case FaqGenerator = 'faq_generator';
    case ReplyDraft = 'reply_draft';
    case Theme = 'theme';
    case Chat = 'chat';

    /**
     * Reason codes of an unavailable feature; the panel turns them into a
     * sentence. Closed set, never shown to the visitor.
     */
    public const string REASON_DISABLED = 'disabled';

    public const string REASON_FEATURE = 'feature';

    public const string REASON_QUEUE = 'queue';

    public const string REASON_PROVIDER = 'provider';

    /**
     * Why the feature may not be used, or null when it may: the assistant
     * and the feature are enabled, the chat has a real queue and the default
     * AI provider has an API key. The provider and key set in the panel take
     * precedence over the environment ({@see AiCredentials}).
     */
    public function unavailableReason(): ?string
    {
        if (config('assistant.enabled') !== true) {
            return self::REASON_DISABLED;
        }

        if (config("assistant.features.{$this->value}") !== true) {
            return self::REASON_FEATURE;
        }

        // The chat answers in a queued job and the panel polls its state, so
        // it needs a real queue; with the sync driver the request would block
        // until the model answers.
        if ($this === self::Chat && config('queue.default') !== 'redis') {
            return self::REASON_QUEUE;
        }

        $credentials = app(AiCredentials::class);
        $credentials->apply();

        return $credentials->isUsable() ? null : self::REASON_PROVIDER;
    }

    /**
     * Whether the feature may be used.
     */
    public function isAvailable(): bool
    {
        return $this->unavailableReason() === null;
    }

    /**
     * The name of the feature shown in the panel.
     */
    public function label(): string
    {
        return (string) __("admin.assistant.features.{$this->value}");
    }
}
