<?php

namespace App\Data\Admin\Themes;

use App\Enums\ThemeFont;
use App\Enums\VisualDirection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Settings of the theme form, sent back under the same names. Null means "as
 * in the base theme".
 */
#[TypeScript]
class ThemeSettingsData extends Data
{
    /**
     * @param  string|null  $radius  One of ThemeOptionsData::$radii.
     * @param  string|null  $effect  One of ThemeOptionsData::$effects.
     */
    public function __construct(
        public ?string $primary,
        public ?string $background,
        public ?string $text,
        public ?VisualDirection $layout,
        public ?ThemeFont $headingFont,
        public ?ThemeFont $bodyFont,
        public ?string $radius,
        public ?string $effect,
    ) {}

    /**
     * A stored value of the wrong type, an unknown layout or font becomes null, so the
     * form of a broken theme still opens.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function fromSettings(array $settings): self
    {
        $text = fn (string $name): ?string => is_string($settings[$name] ?? null) ? $settings[$name] : null;

        return new self(
            primary: $text('primary'),
            background: $text('background'),
            text: $text('text'),
            layout: VisualDirection::tryFrom($text('layout') ?? ''),
            headingFont: ThemeFont::tryFrom($text('headingFont') ?? ''),
            bodyFont: ThemeFont::tryFrom($text('bodyFont') ?? ''),
            radius: $text('radius'),
            effect: $text('effect'),
        );
    }
}
