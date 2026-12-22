<?php

namespace App\Data\Admin\System;

use App\Enums\AiProvider;
use App\Models\AiProviderCredential;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One provider of the AI page: the fields it asks for and what is saved for
 * it (`saved` = it has settings, `hasKey` = a key is stored, never sent;
 * `listsModels` = a model list can be asked for).
 */
#[TypeScript]
class AiProviderOptionData extends Data
{
    public function __construct(
        public AiProvider $value,
        public bool $requiresKey,
        public bool $requiresModel,
        public bool $usesUrl,
        public bool $usesRegion,
        public bool $saved = false,
        public bool $hasKey = false,
        public ?string $model = null,
        public ?string $url = null,
        public ?string $region = null,
        public bool $listsModels = false,
    ) {}

    public static function fromProvider(AiProvider $provider, ?AiProviderCredential $credential = null, bool $listsModels = false): self
    {
        return new self(
            $provider,
            requiresKey: $provider->requiresKey(),
            requiresModel: $provider->requiresModel(),
            usesUrl: $provider->usesUrl(),
            usesRegion: $provider->usesRegion(),
            saved: $credential !== null,
            hasKey: filled($credential?->api_key),
            model: $credential?->model,
            url: $credential?->url,
            region: $credential?->region,
            listsModels: $listsModels,
        );
    }
}
