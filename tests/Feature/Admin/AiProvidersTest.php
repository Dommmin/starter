<?php

use App\Enums\AiProvider;
use App\Enums\AssistantFeature;
use App\Models\AiProviderCredential;
use App\Models\AiSetting;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Assistant\AiCredentials;
use App\Support\Assistant\HostResolver;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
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
    $this->dns = new class extends HostResolver
    {
        /** @var array<string, list<string>> */
        public array $hosts = [
            'api.example.com' => ['93.184.216.34'],
            'other.example.com' => ['93.184.216.34'],
            'intranet.example.com' => ['10.0.0.5'],
            'mixed.example.com' => ['93.184.216.34', '192.168.1.10'],
        ];

        public function addresses(string $host): array
        {
            return $this->hosts[$host] ?? [];
        }
    };
    app()->instance(HostResolver::class, $this->dns);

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

test('the real HTTP stack refuses the redirect before Guzzle can follow it', function (int $status) {
    AiSetting::factory()->create(['provider' => AiProvider::OpenAiCompatible, 'model' => 'synthetic-model', 'url' => 'https://api.example.com/v1']);
    app(AiCredentials::class)->apply();
    // Replaces only the network: Guzzle's own redirect middleware stays.
    $network = new MockHandler([new Response($status, ['Location' => 'http://169.254.169.254/latest']), new Response(200, [], 'internal')]);

    expect(fn () => Http::baseUrl('https://api.example.com/v1')->setHandler($network)->post('chat/completions'))
        ->toThrow(RuntimeException::class, 'redirect');

    expect($network->count())->toBe(1)
        ->and($network->getLastRequest()?->getUri()->getHost())->toBe('api.example.com');
})->with([301, 302, 303, 307, 308]);

/**
 * Applies a panel provider at the address, as a feature does before a call.
 */
function usePanelAddress(string $url): void
{
    AiSetting::factory()->create(['provider' => AiProvider::OpenAiCompatible, 'model' => 'synthetic-model', 'url' => $url]);
    app(AiCredentials::class)->apply();
}

test('a name that starts pointing inside after saving gets no request', function (array $addresses) {
    usePanelAddress('https://api.example.com/v1');
    $this->dns->hosts['api.example.com'] = $addresses;
    $network = new MockHandler([new Response(200)]);

    expect(fn () => Http::baseUrl('https://api.example.com/v1')->setHandler($network)->post('chat/completions'))
        ->toThrow(RuntimeException::class, 'address');

    expect($network->getLastRequest())->toBeNull();
})->with([
    'private network' => [['10.0.0.5']],
    'cloud metadata' => [['169.254.169.254']],
    'loopback v6' => [['::1']],
    'one of several inside' => [['93.184.216.34', '127.0.0.1']],
    'no longer resolves' => [[]],
]);

test('the connection is pinned to the addresses that were just checked', function () {
    usePanelAddress('https://api.example.com:8443/v1');
    $this->dns->hosts['api.example.com'] = ['93.184.216.34', '2606:2800:220:1::1'];
    $network = new MockHandler([new Response(200)]);

    Http::baseUrl('https://api.example.com:8443/v1')->setHandler($network)->post('chat/completions');

    expect($network->getLastOptions()['curl'][CURLOPT_RESOLVE] ?? null)
        ->toBe(['api.example.com:8443:93.184.216.34,[2606:2800:220:1::1]']);
});

test('the server setting for local addresses still pins what it resolved', function () {
    config(['assistant.allow_private_urls' => true]);
    usePanelAddress('http://intranet.example.com/v1');
    $network = new MockHandler([new Response(200)]);

    Http::baseUrl('http://intranet.example.com/v1')->setHandler($network)->post('chat/completions');

    expect($network->getLastOptions()['curl'][CURLOPT_RESOLVE] ?? null)->toBe(['intranet.example.com:80:10.0.0.5']);
});

test('a streamed request to a panel address is refused because it could not be pinned', function () {
    usePanelAddress('https://api.example.com/v1');
    $network = new MockHandler([new Response(200)]);

    expect(fn () => Http::baseUrl('https://api.example.com/v1')->setHandler($network)->withOptions(['stream' => true])->post('chat/completions'))
        ->toThrow(RuntimeException::class, 'stream');

    expect($network->getLastRequest())->toBeNull();
});

test('requests to other addresses are left alone', function () {
    usePanelAddress('https://api.example.com/v1');
    $network = new MockHandler([new Response(200)]);

    Http::setHandler($network)->get('https://intranet.example.com/status');

    expect($network->getLastOptions())->not->toHaveKey('curl');
});

test('every request to the origin of a panel address is guarded, whatever its path', function (string $stored, string $requested) {
    usePanelAddress($stored);
    $this->dns->hosts['api.example.com'] = ['10.0.0.5'];
    $network = new MockHandler([new Response(200)]);

    expect(fn () => Http::setHandler($network)->post($requested))->toThrow(RuntimeException::class, 'address');

    expect($network->getLastRequest())->toBeNull();
})->with([
    'under the stored path' => ['https://api.example.com/v1', 'https://api.example.com/v1/chat/completions'],
    'outside the stored path' => ['https://api.example.com/v1', 'https://api.example.com/other'],
    'sibling prefix' => ['https://api.example.com/v1', 'https://api.example.com/v1beta/chat'],
    'dot segments in the stored path' => ['https://api.example.com/a/../v1', 'https://api.example.com/v1/chat'],
    'differently encoded path' => ['https://api.example.com/%7Eteam/v1', 'https://api.example.com/~team/v1/chat'],
]);

test('a compatible server without a model is stored but never becomes the active provider', function () {
    $this->put(route('admin.system.ai.update'), aiPayload(AiProvider::Mistral, ['model' => 'synthetic-model']));
    $payload = aiPayload(AiProvider::OpenAiCompatible, ['model' => '']);

    $this->put(route('admin.system.ai.update'), $payload)->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole()->provider)->toBe(AiProvider::Mistral)
        ->and(AiProviderCredential::query()->where('provider', AiProvider::OpenAiCompatible->value)->sole()->url)->toBe($payload['url']);

    $this->put(route('admin.system.ai.update'), [...$payload, 'api_key' => ''])
        ->assertSessionHasErrors('model');
    $this->put(route('admin.system.ai.update'), [...$payload, 'api_key' => '', 'model' => 'synthetic-model']);

    expect(AiSetting::query()->sole()->provider)->toBe(AiProvider::OpenAiCompatible);
});

test('the active compatible server cannot lose its model by moving', function () {
    $payload = aiPayload(AiProvider::OpenAiCompatible, ['model' => 'synthetic-model']);
    $this->put(route('admin.system.ai.update'), $payload);

    $this->put(route('admin.system.ai.update'), [...$payload, 'model' => '', 'url' => 'https://other.example.com/v1'])
        ->assertSessionHasErrors('model');
});
