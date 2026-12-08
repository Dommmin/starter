<?php

namespace App\Themes;

use InvalidArgumentException;

/**
 * Every `*Theme.php` class of this directory, validated. A broken theme is a
 * developer error and throws; the tests load the registry, so it cannot ship.
 */
class ThemeRegistry
{
    /** @var array<string, Theme>|null */
    private ?array $themes = null;

    public function __construct(private readonly ThemeValidator $validator) {}

    /**
     * Keyed by slug: the default first, then by slug.
     *
     * @return array<string, Theme>
     */
    public function all(): array
    {
        if ($this->themes !== null) {
            return $this->themes;
        }

        $themes = [];

        foreach (glob(__DIR__.'/*Theme.php') ?: [] as $file) {
            $class = __NAMESPACE__.'\\'.basename($file, '.php');

            if ($class === Theme::class || ! is_subclass_of($class, Theme::class)) {
                continue;
            }

            $theme = new $class;
            $this->validator->validate($theme);

            if (isset($themes[$theme->slug()])) {
                throw new InvalidArgumentException("Duplicate theme slug {$theme->slug()}.");
            }

            $themes[$theme->slug()] = $theme;
        }

        uksort($themes, fn (string $a, string $b): int => [$a !== StudioTheme::SLUG, $a] <=> [$b !== StudioTheme::SLUG, $b]);

        return $this->themes = $themes;
    }

    public function find(?string $slug): ?Theme
    {
        return $slug === null ? null : ($this->all()[$slug] ?? null);
    }

    public function default(): Theme
    {
        return $this->all()[StudioTheme::SLUG];
    }
}
