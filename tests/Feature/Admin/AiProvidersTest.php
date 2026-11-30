<?php

use App\Enums\AiProvider;
use App\Enums\AssistantFeature;
use App\Models\AiSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Assistant\AiCredentials;
use App\Support\Assistant\HostResolver;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\AiManager;

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'assistant.enabled' => true,
        'assistant.allow_private_urls' => false,
        'assistant.features.seo_meta' => true,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => null,
    ]);

    // DNS is a system boundary: no test resolves a real name.
    app()->instance(HostResolver::class, new class extends HostResolver
    {
        public function addresses(string $host): array
        {
            return match ($host) {
                'api.example.com', 'other.example.com' => ['93.184.216.34'],
                'intranet.example.com' => ['10.0.0.5'],
                'mixed.example.com' => ['93.184.216.34', '192.168.1.10'],
                default => [],
            };
        }
    });

    $admin = User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * The smallest valid form payload of a provider.
 *
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function aiPayload(AiProvider $provider, array $overrides = []): array
{
    return [
        'provider' => $provider->value,
        'api_key' => 'synthetic-provider-key',
        ...($provider->requiresModel() ? ['model' => 'synthetic-model'] : []),
        ...($provider->usesUrl() ? ['url' => 'https://api.example.com/v1'] : []),
        ...($provider->usesRegion() ? ['region' => 'eu-central-1'] : []),
        ...$overrides,
    ];
}

test('every text provider of the package can be chosen in the panel', function () {
    expect(array_map(fn (AiProvider $provider): string => $provider->value, AiProvider::cases()))
        ->toEqualCanonicalizing([
            'anthropic', 'openai', 'gemini', 'openrouter', 'mistral', 'deepseek', 'groq', 'xai', 'cohere',
            'bedrock', 'azure', 'ollama', 'openai-compatible',
        ]);

    foreach (AiProvider::cases() as $provider) {
        AiSetting::query()->delete();

        $this->put(route('admin.system.ai.update'), aiPayload($provider))->assertSessionHasNoErrors();

        expect(AiSetting::query()->sole()->provider)->toBe($provider)
            ->and(AssistantFeature::SeoMeta->isAvailable())->toBeTrue()
            ->and(app(AiManager::class)->textProvider()->name())->toBe($provider->value);
    }
});

test('a provider without its required fields is rejected and nothing is saved', function (AiProvider $provider, string $field) {
    $this->put(route('admin.system.ai.update'), aiPayload($provider, [$field => '']))
        ->assertSessionHasErrors($field);

    expect(AiSetting::query()->exists())->toBeFalse();
})->with([
    'azure url' => [AiProvider::Azure, 'url'],
    'azure deployment' => [AiProvider::Azure, 'model'],
    'compatible url' => [AiProvider::OpenAiCompatible, 'url'],
    'compatible model' => [AiProvider::OpenAiCompatible, 'model'],
    'compatible key' => [AiProvider::OpenAiCompatible, 'api_key'],
    'ollama url' => [AiProvider::Ollama, 'url'],
    'bedrock region' => [AiProvider::Bedrock, 'region'],
    'bedrock token' => [AiProvider::Bedrock, 'api_key'],
    'openrouter key' => [AiProvider::OpenRouter, 'api_key'],
]);

test('values that could redirect a request are rejected', function (string $field, string $value) {
    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::Bedrock, [$field => $value]))
        ->assertSessionHasErrors($field);

    expect(AiSetting::query()->exists())->toBeFalse();
})->with([
    'region with a host' => ['region', 'eu-central-1.evil.example'],
    'model with a path' => ['model', '../../files'],
    'model with a query' => ['model', 'name?key=1'],
]);

test('an unsafe API address is rejected', function (string $url) {
    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::OpenAiCompatible, ['url' => $url]))
        ->assertSessionHasErrors('url');

    expect(AiSetting::query()->exists())->toBeFalse();
})->with([
    'plain http' => 'http://api.example.com/v1',
    'other scheme' => 'file:///etc/passwd',
    'credentials' => 'https://user:secret@api.example.com/v1',
    'query' => 'https://api.example.com/v1?token=1',
    'fragment' => 'https://api.example.com/v1#x',
    'localhost' => 'https://localhost/v1',
    'loopback' => 'https://127.0.0.1/v1',
    'loopback v6' => 'https://[::1]/v1',
    'mapped loopback' => 'https://[::ffff:127.0.0.1]/v1',
    'private network' => 'https://192.168.0.10/v1',
    'cloud metadata' => 'https://169.254.169.254/latest',
    'shared address space' => 'https://100.100.100.200/v1',
    'decimal address' => 'https://2130706433/v1',
    'short address' => 'https://127.1/v1',
    'hex address' => 'https://0x7f000001/v1',
    'single label' => 'https://redis/v1',
    'name pointing inside' => 'https://intranet.example.com/v1',
    'name pointing partly inside' => 'https://mixed.example.com/v1',
    'unknown name' => 'https://missing.example.com/v1',
]);

test('only the server configuration opens local addresses', function () {
    config(['assistant.allow_private_urls' => true]);

    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::Ollama, ['url' => 'http://localhost:11434', 'api_key' => '']))
        ->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole()->url)->toBe('http://localhost:11434');

    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::Ollama, ['url' => 'http://api.example.com']))
        ->assertSessionHasErrors('url');
});

test('a new address needs the key again, so the stored one never reaches another server', function () {
    AiSetting::factory()->create([
        'provider' => AiProvider::OpenAiCompatible, 'model' => 'synthetic-model', 'url' => 'https://api.example.com/v1',
    ]);

    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::OpenAiCompatible, ['url' => 'https://other.example.com/v1', 'api_key' => '']))
        ->assertSessionHasErrors('api_key');

    expect(AiSetting::query()->sole()->url)->toBe('https://api.example.com/v1');

    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::OpenAiCompatible, ['model' => 'another-model', 'api_key' => '']))
        ->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole())->model->toBe('another-model')->api_key->toBe('synthetic-panel-key');
});

test('moving a keyless provider drops the stored key instead of moving it', function () {
    AiSetting::factory()->create(['provider' => AiProvider::Ollama, 'url' => 'https://api.example.com']);

    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::Ollama, ['url' => 'https://other.example.com', 'api_key' => '']))
        ->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole())->url->toBe('https://other.example.com')->api_key->toBeNull();
});

test('fields a provider does not use are not stored, and changes are audited without the key', function () {
    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::OpenRouter, [
        'model' => 'mistralai/mistral-small:free', 'url' => 'https://other.example.com', 'region' => 'eu-central-1',
    ]))->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole())->model->toBe('mistralai/mistral-small:free')->url->toBeNull()->region->toBeNull();
    expect(AuditLog::query()->sole()->changes)->toEqual([
        'provider' => ['old' => null, 'new' => 'openrouter'],
        'model' => ['old' => null, 'new' => 'mistralai/mistral-small:free'],
        'api_key' => ['redacted' => true],
    ]);
});

test('the chosen model is used by every feature and removal restores the server configuration', function () {
    $before = config('ai.providers.mistral');
    AiSetting::factory()->create(['provider' => AiProvider::Mistral, 'model' => 'synthetic-model']);

    app(AiCredentials::class)->apply();
    $provider = app(AiManager::class)->textProvider();

    expect([$provider->defaultTextModel(), $provider->cheapestTextModel(), $provider->smartestTextModel()])
        ->toBe(['synthetic-model', 'synthetic-model', 'synthetic-model']);

    AiSetting::query()->delete();
    app(AiCredentials::class)->apply();

    expect(config('ai.providers.mistral'))->toBe($before)->and(config('ai.default'))->toBe('anthropic');
});

test('azure uses the chosen deployment at the chosen address', function () {
    AiSetting::factory()->create(['provider' => AiProvider::Azure, 'model' => 'synthetic-deployment', 'url' => 'https://api.example.com']);

    app(AiCredentials::class)->apply();

    expect(app(AiManager::class)->textProvider()->cheapestTextModel())->toBe('synthetic-deployment')
        ->and(config('ai.providers.azure.url'))->toBe('https://api.example.com');
});

test('a server key is never sent to an address set in the panel', function () {
    config(['ai.providers.ollama.key' => 'synthetic-environment-key']);
    AiSetting::factory()->create(['provider' => AiProvider::Ollama, 'url' => 'https://api.example.com', 'api_key' => null]);

    expect(AssistantFeature::SeoMeta->isAvailable())->toBeTrue()
        ->and(config('ai.providers.ollama.key'))->toBe('');
});

test('a redirect from a panel address is not followed, however the address is written', function (string $url) {
    AiSetting::factory()->create(['provider' => AiProvider::OpenAiCompatible, 'model' => 'synthetic-model', 'url' => $url]);
    Http::fake([
        'api.example.com/*' => Http::response('', 307, ['Location' => 'http://169.254.169.254/latest']),
        '*' => Http::response('internal'),
    ]);
    app(AiCredentials::class)->apply();

    expect(fn () => Http::baseUrl($url)->withToken('synthetic-panel-key')->post('chat/completions'))
        ->toThrow(RuntimeException::class);

    Http::assertSentCount(1);
})->with([
    'plain' => 'https://api.example.com/v1',
    'trailing slash' => 'https://api.example.com/v1/',
    'upper case host and default port' => 'HTTPS://API.Example.com:443/v1',
]);
