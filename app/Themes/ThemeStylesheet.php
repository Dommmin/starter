<?php

namespace App\Themes;

use App\Enums\VisualDirection;

/**
 * Turns themes into CSS. Selectors are built so that the admin panel keeps its
 * own tokens and the visitor's high-contrast preference still wins.
 */
class ThemeStylesheet
{
    /**
     * Tokens of the starter that a palette does not name itself: each follows
     * a base colour the theme sets, unless the theme sets the token too.
     */
    private const array DERIVED = [
        '--surface-subtle' => '--muted',
        '--surface-raised' => '--card',
        '--surface-inverted' => '--foreground',
        '--surface-inverted-foreground' => '--background',
        '--border-subtle' => '--border',
        '--text-subtle' => '--muted-foreground',
        '--brand-subtle' => '--accent',
        '--brand-glow' => '--accent',
        '--brand-text' => '--primary',
    ];

    /** A dark emphasis block in both modes: ink on paper, a raised panel at night. */
    private const array EMPHASIS = [
        'light' => ['--surface-emphasis' => '--foreground', '--surface-emphasis-foreground' => '--background'],
        'dark' => ['--surface-emphasis' => '--secondary', '--surface-emphasis-foreground' => '--foreground'],
    ];

    /**
     * Declarations of a theme per mode, derived tokens included.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function tokens(Theme $theme): array
    {
        return $this->withDerived($theme->tokens());
    }

    /**
     * @param  array{light: array<string, string>, dark: array<string, string>}  $tokens
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function withDerived(array $tokens): array
    {
        foreach (['light', 'dark'] as $mode) {
            foreach (self::sources($mode) as $token => $source) {
                if (isset($tokens[$mode][$source])) {
                    $tokens[$mode][$token] ??= "var({$source})";
                }
            }
        }

        // The light rule outranks `.dark` of app.css, so a light emphasis
        // token without a dark one would replace the value kept there.
        if (array_diff_key(array_intersect_key($tokens['light'], self::EMPHASIS['light']), $tokens['dark']) !== []) {
            $tokens['dark'] += array_intersect_key($this->baseTokens()['dark'], self::EMPHASIS['dark']);
        }

        return $tokens;
    }

    /**
     * The base colour each derived token follows in one mode.
     *
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    public static function sources(string $mode): array
    {
        return self::DERIVED + self::EMPHASIS[$mode];
    }

    /**
     * Every token as the browser sees it in one mode: app.css first, then the
     * theme.
     *
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    public function resolved(Theme $theme, string $mode): array
    {
        return $this->resolvedTokens($theme->tokens(), $mode);
    }

    /**
     * The same for tokens that are not a theme yet.
     *
     * @param  array{light: array<string, string>, dark: array<string, string>}  $tokens  As in Theme::tokens().
     * @param  'light'|'dark'  $mode
     * @return array<string, string>
     */
    public function resolvedTokens(array $tokens, string $mode): array
    {
        $base = $this->baseTokens();
        $tokens = $this->withDerived($tokens);

        return $mode === 'light'
            ? array_replace($base['light'], $tokens['light'])
            : array_replace($base['light'], $base['dark'], $tokens['light'], $tokens['dark']);
    }

    /** The block printed in the document head. */
    public function css(Theme $theme): string
    {
        $tokens = $this->tokens($theme);
        $scope = sprintf("[data-theme='%s']:where(:not([data-surface='admin']))", $theme->documentSlug());

        return implode("\n", array_filter([
            $this->block('html'.$scope, $tokens['light']),
            $this->block('html.dark'.$scope, $tokens['dark']),
        ]));
    }

    /**
     * Blocks for the sample cards of the settings screen: each card shows one
     * mode whatever the mode of the panel is, so it declares every token.
     *
     * @param  iterable<Theme>  $themes
     */
    public function previewCss(iterable $themes): string
    {
        $blocks = [];

        foreach ($themes as $theme) {
            foreach (['light', 'dark'] as $mode) {
                $blocks[] = $this->block(
                    sprintf("[data-appearance-preview][data-theme='%s'][data-mode='%s']", $theme->slug(), $mode),
                    $this->resolved($theme, $mode),
                );
            }
        }

        return implode("\n", $blocks);
    }

    /**
     * Page background of a theme before the stylesheets arrive.
     *
     * @return array{light: string, dark: string}
     */
    public function backgrounds(Theme $theme): array
    {
        $base = $this->baseTokens();
        $tokens = $theme->tokens();

        return [
            'light' => $tokens['light']['--background'] ?? $base['light']['--background'],
            'dark' => $tokens['dark']['--background'] ?? $base['dark']['--background'],
        ];
    }

    /**
     * Fonts and corners a composition sets, read from its stylesheet. The
     * block of a theme comes after that stylesheet, so it has to repeat them.
     *
     * @return array<string, string>
     */
    public function compositionTokens(VisualDirection $layout): array
    {
        if ($layout === VisualDirection::Default) {
            return [];
        }

        $css = (string) file_get_contents(resource_path("css/compositions/{$layout->value}.css"));

        return array_intersect_key(
            $this->declarations($css, "html\\[data-direction='{$layout->value}'\\]"),
            ['--font-sans' => true, '--font-heading' => true, '--radius' => true, '--control-radius' => true],
        );
    }

    /**
     * The studio values, read from the public token blocks of app.css.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function baseTokens(): array
    {
        $css = (string) file_get_contents(resource_path('css/app.css'));

        return [
            'light' => $this->declarations($css, ":root,\n\\[data-appearance-preview\\]"),
            'dark' => $this->declarations($css, "\\.dark,\n\\.dark \\[data-appearance-preview\\]"),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function declarations(string $css, string $selector): array
    {
        preg_match('/^'.$selector.'\s*\{(.*?)^\}/ms', $css, $block);
        preg_match_all('/^\s*(--[a-z0-9-]+):\s*(.+?);$/ms', $block[1] ?? '', $matches, PREG_SET_ORDER);

        return array_map(
            fn (string $value): string => (string) preg_replace(['/\s+/', '/\( /', '/ \)/'], [' ', '(', ')'], trim($value)),
            array_column($matches, 2, 1),
        );
    }

    /**
     * @param  array<string, string>  $tokens
     */
    private function block(string $selector, array $tokens): string
    {
        if ($tokens === []) {
            return '';
        }

        $declarations = array_map(fn (string $name, string $value): string => "{$name}: {$value};", array_keys($tokens), $tokens);

        return $selector.' { '.implode(' ', $declarations).' }';
    }
}
