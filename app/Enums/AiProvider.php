<?php

namespace App\Enums;

/**
 * Text providers of laravel/ai an administrator may choose on the System
 * page; values are the provider keys of `config/ai.php`. The methods say
 * which settings the panel asks for.
 */
enum AiProvider: string
{
    case Anthropic = 'anthropic';
    case OpenAi = 'openai';
    case Gemini = 'gemini';
    case OpenRouter = 'openrouter';
    case Mistral = 'mistral';
    case DeepSeek = 'deepseek';
    case Groq = 'groq';
    case Xai = 'xai';
    case Cohere = 'cohere';
    case Bedrock = 'bedrock';
    case Azure = 'azure';
    case Ollama = 'ollama';
    case OpenAiCompatible = 'openai-compatible';

    public function requiresKey(): bool
    {
        return $this !== self::Ollama;
    }

    /**
     * No usable package default: Azure needs the deployment name.
     */
    public function requiresModel(): bool
    {
        return $this === self::Azure || $this === self::OpenAiCompatible;
    }

    /**
     * Providers hosted at an address the administrator chooses (required).
     */
    public function usesUrl(): bool
    {
        return match ($this) {
            self::Azure, self::Ollama, self::OpenAiCompatible => true,
            default => false,
        };
    }

    public function usesRegion(): bool
    {
        return $this === self::Bedrock;
    }
}
