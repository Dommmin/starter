<?php

use App\Support\Assistant\OpenRouterModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    config(['assistant.openrouter.recommended' => ['vendor/good' => 'bestValue', 'vendor/gone' => 'fewestTokens']]);
});

/**
 * A model as the OpenRouter models endpoint describes it.
 *
 * @param  list<string>  $parameters
 * @param  list<string>  $output
 * @return array<string, mixed>
 */
function openRouterModel(string $id, string $prompt = '0.0000001', string $completion = '0.0000005', array $parameters = ['tools'], array $output = ['text'], ?string $name = null): array
{
    return [
        'id' => $id,
        'name' => $name ?? $id,
        'pricing' => ['prompt' => $prompt, 'completion' => $completion],
        'supported_parameters' => $parameters,
        'architecture' => ['output_modalities' => $output],
    ];
}

test('lists text models with prices per million tokens, recommended and tool models first', function () {
    Http::fake([OpenRouterModels::URL => Http::response(['data' => [
        openRouterModel('vendor/zeta', name: 'Zeta'),
        openRouterModel('vendor/no-tools', parameters: [], name: 'Alpha without tools'),
        openRouterModel('vendor/good', '0.00000013', '0.00000059', name: 'Good model'),
        openRouterModel('vendor/alpha', name: 'Alpha'),
    ]])]);

    $models = app(OpenRouterModels::class)->options();

    expect(array_map(fn ($m) => $m->id, $models))->toBe(['vendor/good', 'vendor/alpha', 'vendor/zeta', 'vendor/no-tools'])
        ->and($models[0]->recommended)->toBe('bestValue')
        ->and($models[0]->promptPerMillion)->toBe(0.13)
        ->and($models[0]->completionPerMillion)->toBe(0.59)
        ->and($models[1]->recommended)->toBeNull()
        ->and($models[3]->supportsTools)->toBeFalse();
});

test('leaves out image-only models, variants of other modes and negative prices become null', function () {
    Http::fake([OpenRouterModels::URL => Http::response(['data' => [
        openRouterModel('vendor/image', output: ['image']),
        openRouterModel('vendor/text:batch'),
        openRouterModel('vendor/text:free', '0', '0'),
        openRouterModel('openrouter/auto', '-1', '-1'),
    ]])]);

    $models = app(OpenRouterModels::class)->options();

    expect(array_map(fn ($m) => $m->id, $models))->toEqualCanonicalizing(['vendor/text:free', 'openrouter/auto'])
        ->and(collect($models)->firstWhere('id', 'openrouter/auto')->promptPerMillion)->toBeNull()
        ->and(collect($models)->firstWhere('id', 'vendor/text:free')->promptPerMillion)->toBe(0.0);
});

test('asks OpenRouter once and serves the cached list afterwards', function () {
    Http::fake([OpenRouterModels::URL => Http::response(['data' => [openRouterModel('vendor/a')]])]);

    app(OpenRouterModels::class)->options();
    app(OpenRouterModels::class)->options();

    Http::assertSentCount(1);
});

test('keeps the last good list when OpenRouter stops answering', function () {
    Http::fake([OpenRouterModels::URL => Http::sequence()
        ->push(['data' => [openRouterModel('vendor/a')]])
        ->push('down', 503)]);
    expect(app(OpenRouterModels::class)->refresh())->toBeTrue();

    Cache::forget('assistant.openrouter-models');

    $models = app(OpenRouterModels::class)->options();

    expect(array_map(fn ($m) => $m->id, $models))->toBe(['vendor/a']);
});

test('returns an empty list without a stored one and does not retry for a few minutes', function () {
    Http::fake([OpenRouterModels::URL => Http::response('down', 503)]);

    expect(app(OpenRouterModels::class)->options())->toBe([])
        ->and(app(OpenRouterModels::class)->options())->toBe([]);

    Http::assertSentCount(1);
});

test('a refresh that fails keeps the stored list and reports it', function () {
    Http::fake([OpenRouterModels::URL => Http::sequence()
        ->push(['data' => [openRouterModel('vendor/a')]])
        ->push(['data' => []])]);
    app(OpenRouterModels::class)->refresh();

    expect(app(OpenRouterModels::class)->refresh())->toBeFalse()
        ->and(array_map(fn ($m) => $m->id, app(OpenRouterModels::class)->options()))->toBe(['vendor/a']);
});

test('the refresh command refreshes the list and survives a failure', function () {
    Http::fake([OpenRouterModels::URL => Http::sequence()
        ->push(['data' => [openRouterModel('vendor/a')]])
        ->push('down', 500)]);
    $this->artisan('assistant:refresh-openrouter-models')->expectsOutputToContain('refreshed')->assertSuccessful();

    $this->artisan('assistant:refresh-openrouter-models')->expectsOutputToContain('did not answer')->assertSuccessful();
});
