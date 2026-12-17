<?php

namespace App\Data\Home;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Stored content of the `contact` section; the form itself (and its token)
 * is page-level (`WelcomePageData::$contactForm`), one per page. `formKey`
 * picks the configured contact form (null: the default `contact` form).
 */
#[TypeScript]
class ContactContentData extends Data
{
    public const int MAX_STEPS = 4;

    /**
     * @param  list<string>  $steps  Empty keeps the translated defaults.
     */
    public function __construct(
        public string $title,
        public ?string $description = null,
        public ?string $formKey = null,
        public bool $showSteps = true,
        public array $steps = [],
        /** Opening hours and contact details of the site settings. */
        public bool $showDetails = false,
    ) {}
}
