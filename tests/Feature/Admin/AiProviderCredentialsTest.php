<?php

use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use App\Models\AiSetting;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config([
        'fortify.require_two_factor_for_admin' => false,
        'ai.default' => 'anthropic',
        'ai.providers.anthropic.key' => null,
    ]);

    $admin = User::factory()->admin()->create();
    test()->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);
});

/**
 * @param  array<string, string>  $overrides
 */
function saveAiProvider(AiProvider $provider, array $overrides = []): void
{
    test()->put(route('admin.system.ai.update'), ['provider' => $provider->value, ...$overrides])
        ->assertSessionHasNoErrors();
}

test('each provider keeps its own key when another one becomes active', function () {
    saveAiProvider(AiProvider::OpenRouter, ['api_key' => 'synthetic-openrouter-key', 'model' => 'vendor/model']);
    saveAiProvider(AiProvider::Anthropic, ['api_key' => 'synthetic-anthropic-key']);

    expect(AiSetting::query()->sole())->provider->toBe(AiProvider::Anthropic)->api_key->toBe('synthetic-anthropic-key');

    // Back to OpenRouter without typing the key again.
    saveAiProvider(AiProvider::OpenRouter, ['api_key' => '', 'model' => 'vendor/model']);

    expect(AiSetting::query()->sole())
        ->provider->toBe(AiProvider::OpenRouter)
        ->api_key->toBe('synthetic-openrouter-key')
        ->model->toBe('vendor/model')
        ->and(AiProviderCredential::query()->count())->toBe(2);

    $raw = DB::table('ai_provider_credentials')->pluck('api_key')->implode(' ');
    expect($raw)->not->toContain('synthetic-openrouter-key')->not->toContain('synthetic-anthropic-key')
        ->and(json_encode(AuditLog::query()->pluck('changes')))->not->toContain('synthetic-openrouter-key');
});

test('a key saved only in the active row, as before this table, survives a switch', function () {
    AiSetting::factory()->create(['provider' => AiProvider::Gemini, 'api_key' => 'synthetic-gemini-key']);

    saveAiProvider(AiProvider::Anthropic, ['api_key' => 'synthetic-anthropic-key']);
    saveAiProvider(AiProvider::Gemini, ['api_key' => '']);

    expect(AiSetting::query()->sole()->api_key)->toBe('synthetic-gemini-key');
});

test('removing the active provider deletes only its key and falls back to the server', function () {
    saveAiProvider(AiProvider::OpenAi, ['api_key' => 'synthetic-openai-key']);
    saveAiProvider(AiProvider::Gemini, ['api_key' => 'synthetic-gemini-key']);

    $this->delete(route('admin.system.ai.destroy', AiProvider::Gemini))->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole())->provider->toBeNull()->api_key->toBeNull()
        ->and(AiProviderCredential::query()->pluck('provider')->all())->toBe([AiProvider::OpenAi]);
});

test('removing an inactive provider leaves the active one alone', function () {
    saveAiProvider(AiProvider::OpenAi, ['api_key' => 'synthetic-openai-key']);
    saveAiProvider(AiProvider::Gemini, ['api_key' => 'synthetic-gemini-key']);

    $this->delete(route('admin.system.ai.destroy', AiProvider::OpenAi))->assertSessionHasNoErrors();

    expect(AiSetting::query()->sole())->provider->toBe(AiProvider::Gemini)->api_key->toBe('synthetic-gemini-key')
        ->and(AiProviderCredential::query()->pluck('provider')->all())->toBe([AiProvider::Gemini]);
});

test('a new address drops the key of that provider only', function () {
    config(['assistant.allow_private_urls' => true]);
    saveAiProvider(AiProvider::OpenAi, ['api_key' => 'synthetic-openai-key']);
    saveAiProvider(AiProvider::Ollama, ['api_key' => 'synthetic-ollama-key', 'url' => 'http://localhost:11434']);
    saveAiProvider(AiProvider::Ollama, ['api_key' => '', 'url' => 'http://localhost:11500']);

    expect(AiSetting::query()->sole()->api_key)->toBeNull();
    saveAiProvider(AiProvider::OpenAi, ['api_key' => '']);
    expect(AiSetting::query()->sole()->api_key)->toBe('synthetic-openai-key');
});

test('the migration copies the key that was already saved', function () {
    $migration = require database_path('migrations/2026_12_22_000000_create_ai_provider_credentials_table.php');
    $migration->down();
    AiSetting::factory()->create(['provider' => AiProvider::Mistral, 'model' => 'synthetic-model', 'api_key' => 'synthetic-mistral-key']);

    $migration->up();

    expect(AiProviderCredential::query()->sole())
        ->provider->toBe(AiProvider::Mistral)
        ->model->toBe('synthetic-model')
        ->api_key->toBe('synthetic-mistral-key');
});

test('the dashboard asks an administrator to set up AI only while nothing can answer', function () {
    config(['assistant.enabled' => true]);

    $this->get(route('admin.index'))
        ->assertInertia(fn ($page) => $page->where('systemWarnings.aiNotConfigured', true));

    saveAiProvider(AiProvider::OpenAi, ['api_key' => 'synthetic-openai-key']);

    $this->get(route('admin.index'))
        ->assertInertia(fn ($page) => $page->where('systemWarnings.aiNotConfigured', false));
});
