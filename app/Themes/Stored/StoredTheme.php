<?php

namespace App\Themes\Stored;

use App\Enums\ThemeFont;
use App\Enums\VisualDirection;
use App\Models\CustomTheme;
use App\Themes\Color;
use App\Themes\CustomCssValidator;
use App\Themes\Theme;
use App\Themes\ThemeContrast;
use App\Themes\ThemePalette;
use App\Themes\ThemeStylesheet;
use App\Themes\ThemeValidator;
use InvalidArgumentException;

/**
 * A theme made in the panel. Its tokens are those of the base theme, then a
 * palette (when a colour was chosen), then fonts and corners of a chosen
 * layout, then the chosen ones, then the overrides. Storefront texts stay with
 * the base; so do composition and decoration, unless a layout was chosen: the
 * decoration would cover its lines and corners.
 *
 * The record is not trusted: token values are printed unescaped, so anything
 * but the known settings, hex colours, colour tokens and CSS that passes
 * CustomCssValidator throws here, and ThemeCatalogue runs ThemeValidator on the
 * result.
 */
final class StoredTheme extends Theme
{
    public const array COLORS = ['primary', 'background', 'text'];

    /** Values of `--radius` and `--control-radius`: square, studio, purple and glass. */
    public const array RADII = ['none' => '0rem', 'small' => '0.5rem', 'medium' => '0.75rem', 'large' => '1.1rem'];

    /** Setting that removes the effect of the base. */
    public const string NO_EFFECT = 'none';

    /** Every setting a record may hold; a missing one keeps the value of the base. */
    public const array SETTINGS = [...self::COLORS, 'layout', 'headingFont', 'bodyFont', 'radius', 'effect'];

    public const string HEX = '/\A#(?:[0-9a-f]{3}|[0-9a-f]{6})\z/i';

    /**
     * The tokens the editor offers, by what they colour. The other tokens are
     * fonts and corners, which have settings of their own, and PANEL_TOKENS.
     */
    public const array COLOR_GROUPS = [
        'page' => ['--background', '--foreground', '--muted', '--muted-foreground', '--text-subtle'],
        'brand' => [
            '--primary', '--primary-foreground', '--secondary', '--secondary-foreground', '--accent', '--accent-foreground',
            '--brand-text', '--brand-subtle', '--brand-glow', '--button-shade',
        ],
        'surfaces' => [
            '--card', '--card-foreground', '--popover', '--popover-foreground', '--surface-subtle', '--surface-raised',
            '--surface-inverted', '--surface-inverted-foreground', '--surface-emphasis', '--surface-emphasis-foreground', '--overlay',
        ],
        'lines' => ['--border', '--border-subtle', '--input', '--ring'],
        'messages' => ['--destructive', '--destructive-foreground'],
    ];

    /**
     * Colours of the charts and the side menu. Only the panel shows them, and
     * custom themes do not style it, so no override may set them. Listed so
     * that a new token has to go here or into COLOR_GROUPS.
     */
    public const array PANEL_TOKENS = [
        '--chart-1', '--chart-2', '--chart-3', '--chart-4', '--chart-5',
        '--sidebar', '--sidebar-foreground', '--sidebar-primary', '--sidebar-primary-foreground',
        '--sidebar-accent', '--sidebar-accent-foreground', '--sidebar-border', '--sidebar-ring',
    ];

    private const string TRANSLUCENT_OKLCH = '/\Aoklch\((?:\d+(?:\.\d+)?%? )(?:\d+(?:\.\d+)? ){2}\/ \d+(?:\.\d+)?%?\)\z/';

    /** Tokens of the base that stay when a palette replaces its colours. */
    private const string KEPT_BY_PALETTE = '/^--(?:chart-\d|destructive|destructive-foreground|sidebar|sidebar-[a-z-]+|font-[a-z]+|radius|control-radius)$/';

    /** The decoration stylesheets set this token, so app.css has no value to fall back to. */
    public const array DECORATION_DEFAULTS = [
        'light' => ['--button-shade' => 'black'],
        'dark' => ['--button-shade' => 'white'],
    ];

    /** @var array<string, string> */
    private readonly array $settings;

    /** @var array{light: array<string, string>, dark: array<string, string>} */
    private readonly array $overrides;

    private readonly ?string $customCss;

    /** @var array{light: array<string, string>, dark: array<string, string>}|null */
    private ?array $tokens = null;

    /**
     * @throws InvalidArgumentException when the record holds anything unknown
     */
    public function __construct(private readonly CustomTheme $record, private readonly Theme $base)
    {
        if (preg_match(CustomTheme::SLUG_PATTERN, $record->slug) !== 1) {
            throw new InvalidArgumentException('Invalid slug.');
        }

        $this->settings = $this->parseSettings($record->settings);
        $this->overrides = $this->parseOverrides($record->overrides ?? []);
        $this->customCss = $this->parseCss($record->custom_css);
    }

    /**
     * @return list<string> Every token an override may set.
     */
    public static function colorTokens(): array
    {
        return array_merge(...array_values(self::COLOR_GROUPS));
    }

    /**
     * Whether an override may give the token this value. Opaque, so that
     * contrast can be measured; only the overlay may let the page through.
     */
    public static function isOverride(string $token, string $value): bool
    {
        if (! in_array($token, self::colorTokens(), true)
            || trim($value) !== $value
            || strlen($value) > ThemeValidator::MAX_VALUE
            || preg_match(ThemeValidator::UNSAFE_VALUE, $value) === 1) {
            return false;
        }

        if ($token === '--overlay' && preg_match(self::TRANSLUCENT_OKLCH, $value) === 1) {
            return true;
        }

        try {
            Color::parse($value);
        } catch (InvalidArgumentException) {
            return false;
        }

        return true;
    }

    public function slug(): string
    {
        return $this->record->slug;
    }

    public function baseSlug(): string
    {
        return $this->base->slug();
    }

    public function documentSlug(): string
    {
        return isset($this->settings['layout']) ? $this->slug() : $this->baseSlug();
    }

    public function name(): string
    {
        return $this->record->name;
    }

    public function effect(): ?string
    {
        $effect = $this->settings['effect'] ?? $this->base->effect();

        return $effect === self::NO_EFFECT ? null : $effect;
    }

    /** CSS that passed CustomCssValidator, or null when the theme has none. */
    public function customCss(): ?string
    {
        return $this->customCss;
    }

    public function layout(): VisualDirection
    {
        return isset($this->settings['layout'])
            ? VisualDirection::from($this->settings['layout'])
            : $this->base->layout();
    }

    public function tokens(): array
    {
        return $this->tokens ??= $this->withOverrides($this->withShape($this->colors()));
    }

    /**
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function colors(): array
    {
        $tokens = $this->base->tokens();

        if (array_intersect_key($this->settings, array_flip(self::COLORS)) === []) {
            return $tokens;
        }

        $variables = (new ThemeStylesheet)->resolved($this->base, 'light');
        $contrast = new ThemeContrast;
        $color = fn (string $setting, string $token): Color => isset($this->settings[$setting])
            ? Color::parse($this->settings[$setting])
            : $contrast->color($token, $variables);

        $palette = (new ThemePalette)->derive(
            $color('primary', '--primary'),
            $color('background', '--background'),
            $color('text', '--foreground'),
        );

        foreach (['light', 'dark'] as $mode) {
            $kept = array_filter(
                $tokens[$mode],
                fn (string $token): bool => preg_match(self::KEPT_BY_PALETTE, $token) === 1,
                ARRAY_FILTER_USE_KEY,
            );
            $tokens[$mode] = [...$kept, ...$palette[$mode]];
        }

        return $tokens;
    }

    /**
     * @param  array{light: array<string, string>, dark: array<string, string>}  $tokens
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function withShape(array $tokens): array
    {
        // Of the base they are among the tokens already.
        $shape = isset($this->settings['layout']) ? (new ThemeStylesheet)->compositionTokens($this->layout()) : [];

        foreach (['bodyFont' => '--font-sans', 'headingFont' => '--font-heading'] as $setting => $token) {
            if (isset($this->settings[$setting])) {
                $shape[$token] = ThemeFont::from($this->settings[$setting])->stack();
            }
        }

        if (isset($this->settings['radius'])) {
            $shape['--radius'] = $shape['--control-radius'] = self::RADII[$this->settings['radius']];
        }

        return ['light' => [...$tokens['light'], ...$shape], 'dark' => [...$tokens['dark'], ...$shape]];
    }

    /**
     * Light values also apply to the dark mode unless it names the token, and
     * an override brings the tokens derived from it. So a mode repeats the
     * value it had before for each of these tokens, unless it overrides the
     * token or the colour the token follows in that mode. Both modes then
     * list the same tokens.
     *
     * @param  array{light: array<string, string>, dark: array<string, string>}  $tokens
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function withOverrides(array $tokens): array
    {
        $names = $this->overrides['light'] + $this->overrides['dark'];

        if ($names === []) {
            return $tokens;
        }

        $stylesheet = new ThemeStylesheet;
        $affected = $names;

        foreach (['light', 'dark'] as $mode) {
            $affected += array_filter(ThemeStylesheet::sources($mode), fn (string $source): bool => isset($names[$source]));
        }

        $changed = [];

        foreach (['light', 'dark'] as $mode) {
            $before = $stylesheet->resolvedTokens($tokens, $mode) + self::DECORATION_DEFAULTS[$mode];
            $following = array_filter(
                ThemeStylesheet::sources($mode),
                fn (string $source): bool => isset($this->overrides[$mode][$source]),
            );
            $changed[$mode] = [
                ...array_map(fn (string $source): string => "var({$source})", $following),
                ...$tokens[$mode],
                ...array_diff_key(array_intersect_key($before, $affected), $following),
                ...$this->overrides[$mode],
            ];
        }

        return ['light' => $changed['light'], 'dark' => $changed['dark']];
    }

    /**
     * @param  array<array-key, mixed>  $settings
     * @return array<string, string>
     */
    private function parseSettings(array $settings): array
    {
        foreach ($settings as $name => $value) {
            $isValid = is_string($value) && match ($name) {
                'primary', 'background', 'text' => preg_match(self::HEX, $value) === 1,
                'layout' => VisualDirection::tryFrom($value) !== null,
                'headingFont', 'bodyFont' => ThemeFont::tryFrom($value) !== null,
                'radius' => isset(self::RADII[$value]),
                'effect' => in_array($value, [self::NO_EFFECT, ...self::EFFECTS], true),
                default => false,
            };

            if (! $isValid) {
                throw new InvalidArgumentException("Invalid setting {$name}.");
            }
        }

        /** @var array<string, string> $settings */
        return $settings;
    }

    /**
     * @param  array<array-key, mixed>  $overrides
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    private function parseOverrides(array $overrides): array
    {
        if (array_diff_key($overrides, ['light' => true, 'dark' => true]) !== []) {
            throw new InvalidArgumentException('Overrides of an unknown mode.');
        }

        $parsed = ['light' => [], 'dark' => []];

        foreach (['light', 'dark'] as $mode) {
            $colors = $overrides[$mode] ?? [];

            if (! is_array($colors)) {
                throw new InvalidArgumentException("Invalid overrides ({$mode}).");
            }

            foreach ($colors as $token => $value) {
                if (! is_string($value) || ! self::isOverride((string) $token, $value)) {
                    throw new InvalidArgumentException("Invalid override of {$token} ({$mode}).");
                }

                $parsed[$mode][$token] = $value;
            }
        }

        return $parsed;
    }

    /**
     * The message goes to the error log, so it does not quote the CSS.
     */
    private function parseCss(?string $css): ?string
    {
        if ($css === null || $css === '') {
            return null;
        }

        $error = (new CustomCssValidator)->error($css);

        return $error === null ? $css : throw new InvalidArgumentException("Invalid custom CSS ({$error}).");
    }
}
