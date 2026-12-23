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
     */
    public function __construct(
        public ?int $themeId,
        public ?string $source,
        public ?string $name,
        public array $settings,
    ) {}

    /** Null for anything that toArray() did not write. */
    public static function fromArray(mixed $draft): ?self
    {
        if (! is_array($draft)) {
            return null;
        }

        [$themeId, $source, $name, $settings] = [$draft['theme_id'] ?? null, $draft['source'] ?? null, $draft['name'] ?? null, $draft['settings'] ?? null];

        return ($themeId === null || is_int($themeId))
            && ($source === null || is_string($source))
            && ($name === null || is_string($name))
            && is_array($settings)
            ? new self($themeId, $source, $name, $settings)
            : null;
    }

    /**
     * @return array{theme_id: int|null, source: string|null, name: string|null, settings: array<array-key, mixed>}
     */
    public function toArray(): array
    {
        return ['theme_id' => $this->themeId, 'source' => $this->source, 'name' => $this->name, 'settings' => $this->settings];
    }
}
