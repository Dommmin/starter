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
     */
    public function __construct(
        public ?int $themeId,
        public ?string $source,
        public ?string $name,
        public array $settings,
        public ?string $version,
    ) {}

    /** Null for anything that toArray() did not write. */
    public static function fromArray(mixed $draft): ?self
    {
        if (! is_array($draft)) {
            return null;
        }

        [$themeId, $source, $name] = [$draft['theme_id'] ?? null, $draft['source'] ?? null, $draft['name'] ?? null];
        [$settings, $version] = [$draft['settings'] ?? null, $draft['version'] ?? null];

        return ($themeId === null || is_int($themeId))
            && ($source === null || is_string($source))
            && ($name === null || is_string($name))
            && is_array($settings)
            && ($themeId === null ? $version === null : is_string($version))
            ? new self($themeId, $source, $name, $settings, $version)
            : null;
    }

    /**
     * @return array{theme_id: int|null, source: string|null, name: string|null, settings: array<array-key, mixed>, version: string|null}
     */
    public function toArray(): array
    {
        return [
            'theme_id' => $this->themeId,
            'source' => $this->source,
            'name' => $this->name,
            'settings' => $this->settings,
            'version' => $this->version,
        ];
    }
}
