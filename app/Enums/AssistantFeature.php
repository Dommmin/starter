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
    case Chat = 'chat';

    /**
     * Whether the feature may be used: the assistant and the feature are
     * enabled and the default AI provider has an API key. The provider and
     * key set in the panel take precedence over the environment
     * ({@see AiCredentials}).
     */
    public function isAvailable(): bool
    {
        if (config('assistant.enabled') !== true || config("assistant.features.{$this->value}") !== true) {
            return false;
        }

        // The chat answers in a queued job and the panel polls its state, so
        // it needs a real queue; with the sync driver the request would block
        // until the model answers.
        if ($this === self::Chat && config('queue.default') !== 'redis') {
            return false;
        }

        $credentials = app(AiCredentials::class);
        $credentials->apply();

        return $credentials->isUsable();
    }

    /**
     * The name of the feature shown in the panel.
     */
    public function label(): string
    {
        return (string) __("admin.assistant.features.{$this->value}");
    }
}
