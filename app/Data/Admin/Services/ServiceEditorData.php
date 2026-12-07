<?php

namespace App\Data\Admin\Services;

use App\Data\Content\ContentLocalesData;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/services/create` and `admin/services/edit` screens.
 */
#[TypeScript]
class ServiceEditorData extends Data
{
    public function __construct(
        public ServiceFormData $service,
        public ContentLocalesData $locales,
        public ServiceAbilitiesData $can,
    ) {}
}
