<?php

namespace App\Data\Admin\System;

use App\Enums\AiProvider;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * `ai` prop of the AI page. No API key is ever sent:
 * `hasPanelKey` only says whether the panel stores one, `hasPanelSettings`
 * whether its settings are complete (a provider may need no key).
 * `provider` is the panel provider (null = none set). `environmentConfigured` says whether
 * the AI_PROVIDER and provider key environment values configure a fallback;
 * `assistantEnabled` mirrors AI_FEATURES_ENABLED; without `canUpdate` the
 * page is read-only.
 */
#[TypeScript]
class AiSettingsData extends Data
{
    /**
     * @param  list<AiProviderOptionData>  $providers
     */
    public function __construct(
        public ?AiProvider $provider,
        public ?string $model,
        public ?string $url,
        public ?string $region,
        public bool $hasPanelKey,
        public bool $hasPanelSettings,
        public bool $environmentConfigured,
        public bool $assistantEnabled,
        #[DataCollectionOf(AiProviderOptionData::class)]
        public array $providers,
        public bool $canUpdate,
    ) {}
}
