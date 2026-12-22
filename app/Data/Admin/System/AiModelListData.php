<?php

namespace App\Data\Admin\System;

use App\Enums\AiProvider;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The models of the provider the form asked about; the provider travels with
 * them so the list of another one is never shown.
 */
#[TypeScript]
class AiModelListData extends Data
{
    /**
     * @param  list<AiModelData>  $models
     */
    public function __construct(
        public AiProvider $provider,
        #[DataCollectionOf(AiModelData::class)]
        public array $models,
    ) {}
}
