<?php

use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use App\Support\Assistant\HostResolver;
use App\Support\Assistant\ProviderModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config(['assistant.allow_private_urls' => false]);
    Http::preventStrayRequests();

    // DNS is a system boundary: no test resolves a real name.
    app()->instance(HostResolver::class, new class extends HostResolver
    {
        public function addresses(string $host): array
        {
            return ['api.example.com' => ['93.184.216.34'], 'intranet.example.com' => ['10.0.0.5']][$host] ?? [];
        }
    });
});

/**
 * @return list<string>
 */
function modelIds(AiProvider $provider): array
{
    return array_map(fn ($model) => $model->id, app(ProviderModels::class)->options($provider));
}

test('asks each provider with its saved key and keeps only chat models', function (AiProvider $provider, string $url, array $body, string $header, string $value, array $expected) {
    AiProviderCredential::factory()->create(['provider' => $provider, 'api_key' => 'synthetic-list-key']);
    Http::fake([$url.'*' => Http::response($body)]);

    expect(modelIds($provider))->toBe($expected);

    Http::assertSent(fn ($request) => str_starts_with($request->url(), $url) && $request->hasHeader($header, $value));
})->with([
    'anthropic' => [
        AiProvider::Anthropic, 'https://api.anthropic.com/v1/models',
        ['data' => [['id' => 'claude-b', 'display_name' => 'Claude B'], ['id' => 'claude-a', 'display_name' => 'Claude A']]],
        'x-api-key', 'synthetic-list-key', ['claude-a', 'claude-b'],
    ],
    'openai' => [
        AiProvider::OpenAi, 'https://api.openai.com/v1/models',
        ['data' => [['id' => 'gpt-x'], ['id' => 'text-embedding-3'], ['id' => 'whisper-1'], ['id' => 'tts-1'], ['id' => 'dall-e-3'], ['id' => 'gpt-image-2'], ['id' => 'omni-moderation']]],
        'Authorization', 'Bearer synthetic-list-key', ['gpt-x'],
    ],
    'gemini' => [
        AiProvider::Gemini, 'https://generativelanguage.googleapis.com/v1beta/models',
        ['models' => [
            ['name' => 'models/gemini-x', 'displayName' => 'Gemini X', 'supportedGenerationMethods' => ['generateContent']],
            ['name' => 'models/embed-x', 'supportedGenerationMethods' => ['embedContent']],
        ]],
        'x-goog-api-key', 'synthetic-list-key', ['gemini-x'],
    ],
    'mistral' => [
        AiProvider::Mistral, 'https://api.mistral.ai/v1/models',
        ['data' => [
            ['id' => 'mistral-x', 'capabilities' => ['completion_chat' => true, 'function_calling' => true]],
            ['id' => 'mistral-x', 'capabilities' => ['completion_chat' => true]],
            ['id' => 'mistral-embed', 'capabilities' => ['completion_chat' => false]],
        ]],
        'Authorization', 'Bearer synthetic-list-key', ['mistral-x'],
    ],
    'deepseek' => [
        AiProvider::DeepSeek, 'https://api.deepseek.com/models', ['data' => [['id' => 'deepseek-x']]],
        'Authorization', 'Bearer synthetic-list-key', ['deepseek-x'],
    ],
    'groq' => [
        AiProvider::Groq, 'https://api.groq.com/openai/v1/models',
        ['data' => [['id' => 'llama-x'], ['id' => 'whisper-large'], ['id' => 'llama-guard']]],
        'Authorization', 'Bearer synthetic-list-key', ['llama-x'],
    ],
    'xai' => [
        AiProvider::Xai, 'https://api.x.ai/v1/models', ['data' => [['id' => 'grok-x'], ['id' => 'grok-imagine']]],
        'Authorization', 'Bearer synthetic-list-key', ['grok-x'],
    ],
    'cohere' => [
        AiProvider::Cohere, 'https://api.cohere.com/v1/models', ['models' => [['name' => 'command-x']]],
        'Authorization', 'Bearer synthetic-list-key', ['command-x'],
    ],
]);

test('asks a server set in the panel at its own address', function (AiProvider $provider, string $expected, array $body) {
    AiProviderCredential::factory()->create(['provider' => $provider, 'url' => 'https://api.example.com/base/', 'api_key' => 'synthetic-list-key']);
    Http::fake(['api.example.com/*' => Http::response($body)]);

    expect(modelIds($provider))->toBe(['local-x']);

    Http::assertSent(fn ($request) => $request->url() === $expected);
})->with([
    'ollama' => [AiProvider::Ollama, 'https://api.example.com/base/api/tags', ['models' => [['name' => 'local-x']]]],
    'openai compatible' => [AiProvider::OpenAiCompatible, 'https://api.example.com/base/models', ['data' => [['id' => 'local-x']]]],
]);

test('sends nothing to an address that now points inside', function () {
    AiProviderCredential::factory()->create(['provider' => AiProvider::OpenAiCompatible, 'url' => 'https://intranet.example.com/v1']);
    Http::fake();

    expect(modelIds(AiProvider::OpenAiCompatible))->toBe([]);

    Http::assertNothingSent();
});

test('does not ask without a saved key, and never for providers without a list', function () {
    AiProviderCredential::factory()->create(['provider' => AiProvider::Anthropic, 'api_key' => null]);
    AiProviderCredential::factory()->create(['provider' => AiProvider::Azure, 'url' => 'https://api.example.com']);
    AiProviderCredential::factory()->create(['provider' => AiProvider::Bedrock]);
    Http::fake();

    foreach ([AiProvider::Anthropic, AiProvider::Gemini, AiProvider::Azure, AiProvider::Bedrock] as $provider) {
        expect(modelIds($provider))->toBe([]);
    }

    Http::assertNothingSent();
});

test('caches the list per saved key', function () {
    $credential = AiProviderCredential::factory()->create(['provider' => AiProvider::OpenAi, 'api_key' => 'synthetic-first-key']);
    Http::fake(['api.openai.com/*' => Http::sequence()
        ->push(['data' => [['id' => 'gpt-first']]])
        ->push(['data' => [['id' => 'gpt-second']]])]);

    expect(modelIds(AiProvider::OpenAi))->toBe(['gpt-first'])
        ->and(modelIds(AiProvider::OpenAi))->toBe(['gpt-first']);

    $credential->api_key = 'synthetic-second-key';
    $credential->save();

    expect(modelIds(AiProvider::OpenAi))->toBe(['gpt-second']);
});

test('returns nothing when the provider refuses and waits before asking again', function () {
    AiProviderCredential::factory()->create(['provider' => AiProvider::OpenAi]);
    Http::fake(['api.openai.com/*' => Http::response('nope', 401)]);

    expect(modelIds(AiProvider::OpenAi))->toBe([])->and(modelIds(AiProvider::OpenAi))->toBe([]);

    Http::assertSentCount(1);
});
