<?php

namespace App\Data\Admin\System;

use App\Enums\AiProvider;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One provider of the System page select and the fields it asks for.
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
    ) {}

    public static function fromProvider(AiProvider $provider): self
    {
        return new self(
            $provider,
            requiresKey: $provider->requiresKey(),
            requiresModel: $provider->requiresModel(),
            usesUrl: $provider->usesUrl(),
            usesRegion: $provider->usesRegion(),
        );
    }
}
