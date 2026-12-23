<?php

namespace App\Data\Admin\Themes;

use App\Models\CustomTheme;
use App\Themes\Stored\StoredTheme;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Overrides and custom CSS of a theme. Only for accounts with
 * `themes.advanced`: never put it into props of anyone else.
 */
#[TypeScript]
class ThemeAdvancedData extends Data
{
    /**
     * @param  array{light: array<string, string>, dark: array<string, string>}  $overrides  Values by token.
     */
    public function __construct(
        #[LiteralTypeScriptType('{ light: Record<string, string>; dark: Record<string, string> }')]
        public array $overrides,
        public string $customCss,
    ) {}

    /**
     * Entries of an unknown token or of the wrong type are left out, so the
     * form of a broken theme still opens; saving it repairs the theme. So are
     * invalid values of tokens the form has no field for.
     */
    public static function fromRecord(CustomTheme $theme): self
    {
        $overrides = ['light' => [], 'dark' => []];

        foreach (array_keys($overrides) as $mode) {
            $stored = data_get($theme->overrides, $mode);

            foreach (is_array($stored) ? $stored : [] as $token => $value) {
                if (is_string($value) && in_array($token, StoredTheme::colorTokens(), true)
                    && (! in_array($token, StoredTheme::PANEL_TOKENS, true) || StoredTheme::isOverride($token, $value))) {
                    $overrides[$mode][$token] = $value;
                }
            }
        }

        return new self($overrides, $theme->custom_css ?? '');
    }
}
