<?php

namespace App\Support\Assistant;

use App\Data\Admin\System\OpenRouterModelData;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The models OpenRouter offers, for the select of the System page. The list
 * comes from the public models endpoint (no key, no personal data is sent)
 * and is cached for a day; when OpenRouter does not answer, the last good
 * list is used, and without one the panel keeps its plain text field.
 */
final class OpenRouterModels
{
    public const string URL = 'https://openrouter.ai/api/v1/models';

    private const string FRESH_KEY = 'assistant.openrouter-models';

    private const string STALE_KEY = 'assistant.openrouter-models.stale';

    private const string FAILED_KEY = 'assistant.openrouter-models.failed';

    private const int TTL_HOURS = 24;

    private const int RETRY_MINUTES = 10;

    /**
     * Models for the select: recommended ones first, then models that call
     * tools by name, then the rest (the chat needs tools to work).
     *
     * @return list<OpenRouterModelData>
     */
    public function options(): array
    {
        $recommended = $this->recommended();
        $models = collect($this->all())->map(
            fn (array $model): OpenRouterModelData => new OpenRouterModelData(
                $model['id'],
                $model['name'],
                $model['prompt'],
                $model['completion'],
                $model['tools'],
                $recommended[$model['id']] ?? null,
            ),
        );

        return array_values($models
            ->sortBy([
                fn (OpenRouterModelData $a, OpenRouterModelData $b): int => ($b->recommended !== null) <=> ($a->recommended !== null),
                fn (OpenRouterModelData $a, OpenRouterModelData $b): int => $b->supportsTools <=> $a->supportsTools,
                fn (OpenRouterModelData $a, OpenRouterModelData $b): int => strcasecmp($a->name, $b->name),
            ])
            ->all());
    }

    /**
     * Fetch the list now and replace the cached one (the scheduled refresh).
     * Returns false and keeps the old list when OpenRouter does not answer.
     */
    public function refresh(): bool
    {
        $models = $this->fetch();

        if ($models === null) {
            return false;
        }

        $this->store($models);

        return true;
    }

    /**
     * @return list<array{id: string, name: string, prompt: float|null, completion: float|null, tools: bool}>
     */
    private function all(): array
    {
        $fresh = Cache::get(self::FRESH_KEY);

        if (is_array($fresh)) {
            return array_values($fresh);
        }

        $stale = Cache::get(self::STALE_KEY);
        $stale = is_array($stale) ? array_values($stale) : [];

        // After a failure the next try waits a few minutes, so a slow or
        // dead OpenRouter does not slow down every System page load.
        if (Cache::has(self::FAILED_KEY)) {
            return $stale;
        }

        $models = $this->fetch();

        if ($models === null) {
            Cache::put(self::FAILED_KEY, true, now()->addMinutes(self::RETRY_MINUTES));

            return $stale;
        }

        $this->store($models);

        return $models;
    }

    /**
     * @param  list<array{id: string, name: string, prompt: float|null, completion: float|null, tools: bool}>  $models
     */
    private function store(array $models): void
    {
        Cache::put(self::FRESH_KEY, $models, now()->addHours(self::TTL_HOURS));
        Cache::forever(self::STALE_KEY, $models);
        Cache::forget(self::FAILED_KEY);
    }

    /**
     * @return list<array{id: string, name: string, prompt: float|null, completion: float|null, tools: bool}>|null
     */
    private function fetch(): ?array
    {
        try {
            $response = Http::timeout(8)->acceptJson()->get(self::URL);
        } catch (Throwable) {
            return null;
        }

        $data = $response->successful() ? $response->json('data') : null;

        if (! is_array($data)) {
            return null;
        }

        $models = [];

        foreach ($data as $item) {
            $model = is_array($item) ? $this->parse($item) : null;

            if ($model !== null) {
                $models[] = $model;
            }
        }

        return $models === [] ? null : $models;
    }

    /**
     * A text model with a plain id; variants such as `:batch` or `:tee` are
     * other ways to run the same model and are left out (`:free` stays).
     *
     * @param  array<string, mixed>  $item
     * @return array{id: string, name: string, prompt: float|null, completion: float|null, tools: bool}|null
     */
    private function parse(array $item): ?array
    {
        $id = $item['id'] ?? null;

        if (! is_string($id) || $id === '' || (str_contains($id, ':') && ! str_ends_with($id, ':free'))) {
            return null;
        }

        $output = data_get($item, 'architecture.output_modalities');

        if (is_array($output) && ! in_array('text', $output, true)) {
            return null;
        }

        $name = $item['name'] ?? null;
        $parameters = $item['supported_parameters'] ?? [];

        return [
            'id' => $id,
            'name' => is_string($name) && $name !== '' ? $name : $id,
            'prompt' => $this->perMillion(data_get($item, 'pricing.prompt')),
            'completion' => $this->perMillion(data_get($item, 'pricing.completion')),
            'tools' => is_array($parameters) && in_array('tools', $parameters, true),
        ];
    }

    /**
     * USD per million tokens from the price per token OpenRouter gives;
     * null for a missing, invalid or negative (variable) price.
     */
    private function perMillion(mixed $perToken): ?float
    {
        if (! is_numeric($perToken) || (float) $perToken < 0) {
            return null;
        }

        return round((float) $perToken * 1_000_000, 4);
    }

    /**
     * @return array<string, string>
     */
    private function recommended(): array
    {
        /** @var array<string, string> $recommended */
        $recommended = config('assistant.openrouter.recommended', []);

        return $recommended;
    }
}
