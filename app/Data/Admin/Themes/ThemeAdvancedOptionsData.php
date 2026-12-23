<?php

namespace App\Data\Admin\Themes;

use App\Themes\Stored\StoredTheme;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What the advanced part of the theme form is built from. Its presence means
 * that the account holds `themes.advanced`.
 */
#[TypeScript]
class ThemeAdvancedOptionsData extends Data
{
    /**
     * @param  list<array{id: string, tokens: list<string>}>  $groups  The colour tokens the editor offers, each once.
     * @param  array{light: array<string, string>, dark: array<string, string>}  $colors  See ThemeTokenColors.
     */
    public function __construct(
        #[LiteralTypeScriptType('{ id: string; tokens: string[] }[]')]
        public array $groups,
        #[LiteralTypeScriptType('{ light: Record<string, string>; dark: Record<string, string> }')]
        public array $colors,
    ) {}

    /**
     * @param  array{light: array<string, string>, dark: array<string, string>}  $colors
     */
    public static function withColors(array $colors): self
    {
        $groups = [];

        foreach (StoredTheme::COLOR_GROUPS as $id => $tokens) {
            $groups[] = ['id' => $id, 'tokens' => $tokens];
        }

        return new self($groups, $colors);
    }
}
