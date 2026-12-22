<?php

namespace App\Support\Assistant;

use App\Data\Admin\System\AiModelData;
use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The chat models a provider offers, for the select of the AI page. Each
 * provider is asked with the key saved for it (OpenRouter needs none, see
 * {@see OpenRouterModels}); the list is cached for a day per key and address.
 * Azure (deployments) and Bedrock have no simple list, so the panel keeps its
 * text field for them, as it does when a provider does not answer.
 */
final class ProviderModels
{
    private const int TTL_HOURS = 24;

    private const int RETRY_MINUTES = 10;

    /**
     * Model kinds the chat cannot use, by parts of their id.
     */
    private const string NOT_CHAT = '/embed|whisper|tts|dall-e|image|imagine|video|audio|realtime|transcribe|moderation|guard|sora|davinci|babbage/i';

    public function __construct(private readonly OpenRouterModels $openRouter) {}

    /**
     * Whether a list can be asked for with what is saved for the provider.
     */
    public function canList(AiProvider $provider, ?AiProviderCredential $credential): bool
    {
        return match ($provider) {
            AiProvider::OpenRouter => true,
            AiProvider::Azure, AiProvider::Bedrock => false,
            AiProvider::Ollama, AiProvider::OpenAiCompatible => filled($credential?->url)
                && (! $provider->requiresKey() || filled($credential->api_key)),
            default => filled($credential?->api_key),
        };
    }

    /**
     * @return list<AiModelData>
     */
    public function options(AiProvider $provider): array
    {
        if ($provider === AiProvider::OpenRouter) {
            return $this->openRouter->options();
        }

        $credential = AiProviderCredential::byProvider()[$provider->value] ?? null;

        if ($credential === null || ! $this->canList($provider, $credential)) {
            return [];
        }

        $models = array_map(
            fn (array $model): AiModelData => new AiModelData($model['id'], $model['name'], null, null, $model['tools'], null),
            $this->cached($provider, $credential),
        );

        usort($models, fn (AiModelData $a, AiModelData $b): int => strnatcasecmp($a->name, $b->name));

        return $models;
    }

    /**
     * @return list<array{id: string, name: string, tools: bool}>
     */
    private function cached(AiProvider $provider, AiProviderCredential $credential): array
    {
        // A keyed hash: a new key or address asks again, and the cache never
        // holds the key.
        $key = "assistant.models.{$provider->value}.".hash_hmac('sha256', "{$credential->url}\n{$credential->api_key}", (string) config('app.key'));
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return array_values($cached);
        }

        $models = $this->fetch($provider, $credential);
        Cache::put($key, $models, $models === [] ? now()->addMinutes(self::RETRY_MINUTES) : now()->addHours(self::TTL_HOURS));

        return $models;
    }

    /**
     * @return list<array{id: string, name: string, tools: bool}>
     */
    private function fetch(AiProvider $provider, AiProviderCredential $credential): array
    {
        $key = (string) $credential->api_key;

        try {
            $response = match ($provider) {
                AiProvider::Anthropic => $this->client()
                    ->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
                    ->get($this->base($provider, 'https://api.anthropic.com/v1').'/models', ['limit' => 1000]),
                AiProvider::Gemini => $this->client()
                    ->withHeaders(['x-goog-api-key' => $key])
                    ->get($this->base($provider, 'https://generativelanguage.googleapis.com/v1beta').'/models', ['pageSize' => 1000]),
                AiProvider::Cohere => $this->client()->withToken($key)
                    ->get('https://api.cohere.com/v1/models', ['endpoint' => 'chat', 'page_size' => 1000]),
                AiProvider::Ollama => $this->panelClient($key)->get(rtrim((string) $credential->url, '/').'/api/tags'),
                AiProvider::OpenAiCompatible => $this->panelClient($key)->get(rtrim((string) $credential->url, '/').'/models'),
                AiProvider::OpenAi => $this->client()->withToken($key)->get($this->base($provider, 'https://api.openai.com/v1').'/models'),
                AiProvider::Mistral => $this->client()->withToken($key)->get('https://api.mistral.ai/v1/models'),
                AiProvider::DeepSeek => $this->client()->withToken($key)->get('https://api.deepseek.com/models'),
                AiProvider::Groq => $this->client()->withToken($key)->get('https://api.groq.com/openai/v1/models'),
                AiProvider::Xai => $this->client()->withToken($key)->get('https://api.x.ai/v1/models'),
                default => null,
            };
        } catch (Throwable) {
            return [];
        }

        if ($response === null || ! $response->successful()) {
            return [];
        }

        $items = $response->json(match ($provider) {
            AiProvider::Gemini, AiProvider::Cohere, AiProvider::Ollama => 'models',
            default => 'data',
        });
        $models = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $model = is_array($item) ? $this->parse($provider, $item) : null;

            if ($model !== null) {
                $models[$model['id']] ??= $model;
            }
        }

        return array_values($models);
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return array{id: string, name: string, tools: bool}|null
     */
    private function parse(AiProvider $provider, array $item): ?array
    {
        $id = $item[match ($provider) {
            AiProvider::Gemini, AiProvider::Cohere, AiProvider::Ollama => 'name',
            default => 'id',
        }] ?? null;

        if (! is_string($id) || $id === '') {
            return null;
        }

        if ($provider === AiProvider::Gemini) {
            $methods = $item['supportedGenerationMethods'] ?? [];

            if (! is_array($methods) || ! in_array('generateContent', $methods, true)) {
                return null;
            }

            $id = (string) preg_replace('#^models/#', '', $id);
        }

        // A server of one's own may name its models anything.
        $own = $provider === AiProvider::Ollama || $provider === AiProvider::OpenAiCompatible;

        if ((! $own && preg_match(self::NOT_CHAT, $id) === 1) || data_get($item, 'capabilities.completion_chat') === false) {
            return null;
        }

        $name = $item['display_name'] ?? $item['displayName'] ?? null;

        return [
            'id' => $id,
            'name' => is_string($name) && $name !== '' ? $name : $id,
            // Only a provider that says no is marked as without tools.
            'tools' => $provider !== AiProvider::Mistral || data_get($item, 'capabilities.function_calling') === true,
        ];
    }

    /**
     * The server configuration may point a provider at a gateway.
     */
    private function base(AiProvider $provider, string $default): string
    {
        $url = config("ai.providers.{$provider->value}.url");

        return rtrim(is_string($url) && $url !== '' ? $url : $default, '/');
    }

    private function client(): PendingRequest
    {
        return Http::timeout(8)->acceptJson()->withOptions(['allow_redirects' => false]);
    }

    /**
     * For an address set in the panel: checked and pinned right before
     * sending by {@see GuardAiEndpointRequests}.
     */
    private function panelClient(string $key): PendingRequest
    {
        $client = $this->client()->withOptions([GuardAiEndpointRequests::OPTION => true]);

        return $key === '' ? $client : $client->withToken($key);
    }
}
