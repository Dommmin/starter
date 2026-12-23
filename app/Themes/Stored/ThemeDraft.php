<?php

namespace App\Themes\Stored;

/**
 * Unsaved changes of the theme form: of a stored theme (`themeId`) or of a new
 * copy (`source`, a slug). Kept in the session as a plain array.
 */
final readonly class ThemeDraft
{
    /**
     * @param  array<array-key, mixed>  $settings  Checked by StoredTheme each time a theme is built.
     * @param  string|null  $version  Of the form of a stored theme when it was loaded; null for a new copy.
     * @param  array{overrides?: array<array-key, mixed>|null, custom_css?: string|null}  $advanced  Only the columns that were changed; checked like the settings.
     */
    public function __construct(
        public ?int $themeId,
        public ?string $source,
        public ?string $name,
        public array $settings,
        public ?string $version,
        public array $advanced = [],
    ) {}

    /** The same changes without the ones that need `themes.advanced`. */
    public function withoutAdvanced(): self
    {
        return new self($this->themeId, $this->source, $this->name, $this->settings, $this->version);
    }

    /** Null for anything that toArray() did not write. */
    public static function fromArray(mixed $draft): ?self
    {
        if (! is_array($draft)) {
            return null;
        }

        [$themeId, $source, $name] = [$draft['theme_id'] ?? null, $draft['source'] ?? null, $draft['name'] ?? null];
        [$settings, $version] = [$draft['settings'] ?? null, $draft['version'] ?? null];

        $advanced = $draft['advanced'] ?? [];

        return ($themeId === null || is_int($themeId))
            && ($source === null || is_string($source))
            && ($name === null || is_string($name))
            && is_array($settings)
            && ($themeId === null ? $version === null : is_string($version))
            && self::isAdvanced($advanced)
            ? new self($themeId, $source, $name, $settings, $version, $advanced)
            : null;
    }

    /**
     * @phpstan-assert-if-true array{overrides?: array<array-key, mixed>|null, custom_css?: string|null} $advanced
     */
    private static function isAdvanced(mixed $advanced): bool
    {
        return is_array($advanced)
            && array_diff_key($advanced, ['overrides' => true, 'custom_css' => true]) === []
            && (! isset($advanced['overrides']) || is_array($advanced['overrides']))
            && (! isset($advanced['custom_css']) || is_string($advanced['custom_css']));
    }

    /**
     * @return array{theme_id: int|null, source: string|null, name: string|null, settings: array<array-key, mixed>, version: string|null, advanced?: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'theme_id' => $this->themeId,
            'source' => $this->source,
            'name' => $this->name,
            'settings' => $this->settings,
            'version' => $this->version,
            ...($this->advanced === [] ? [] : ['advanced' => $this->advanced]),
        ];
    }
}
