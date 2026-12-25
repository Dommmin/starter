<?php

namespace App\Themes;

use App\Enums\VisualDirection;
use App\Models\CustomTheme;
use App\Themes\Stored\StoredTheme;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Every theme an administrator can choose: those of app/Themes and those made
 * in the panel. ThemeRegistry stays the source for code alone (`APP_THEME`,
 * `app:init`, tests without a database).
 *
 * A stored theme that no longer passes (its base or a token was removed) is
 * reported and left out, so the site falls back like after an unknown slug.
 *
 * Rows are cached as plain arrays under {@see self::CACHE_KEY}; saving or
 * deleting a CustomTheme forgets them. The lifetime only bounds a race: a
 * request that read the old rows may store them just after a commit.
 *
 * The instance is scoped: it reports a broken theme once per request, and a
 * queue worker starts every job afresh.
 */
class ThemeCatalogue
{
    public const string CACHE_KEY = 'custom-themes.v1';

    private const int CACHE_SECONDS = 600;

    /** @var array<string, array<string, mixed>>|null */
    private ?array $rows = null;

    /** @var array<string, StoredTheme|null> */
    private array $stored = [];

    public function __construct(
        private readonly ThemeRegistry $registry,
        private readonly ThemeValidator $validator,
    ) {}

    /**
     * Keyed by slug: the themes of the code first, then the stored ones by name.
     *
     * @return array<string, Theme>
     */
    public function all(): array
    {
        $stored = array_map(fn (string $slug): ?StoredTheme => $this->stored($slug), array_keys($this->rows()));
        $themes = $this->registry->all();

        foreach (array_filter($stored) as $theme) {
            $themes[$theme->slug()] = $theme;
        }

        return $themes;
    }

    public function find(?string $slug): ?Theme
    {
        return $slug === null ? null : ($this->registry->find($slug) ?? $this->stored($slug));
    }

    /** Name in the current language; a stored theme has the one its author typed. */
    public function name(Theme $theme): string
    {
        return $theme instanceof StoredTheme ? $theme->name() : __("admin.themes.{$theme->slug()}.name");
    }

    /**
     * Decoration of the base theme, or the composition chosen in its place,
     * and the stylesheet that draws the effect when the first one does not.
     *
     * @return list<string>
     */
    public function stylesheets(Theme $theme): array
    {
        $isDecorated = $theme->documentSlug() === $theme->baseSlug();
        $paths = match (true) {
            $isDecorated => ["resources/css/themes/{$theme->baseSlug()}.css"],
            $theme->layout() === VisualDirection::Default => [],
            default => ["resources/css/compositions/{$theme->layout()->value}.css"],
        };
        $effect = $theme->effect();

        if ($effect !== null && ! ($isDecorated && $this->registry->find($theme->baseSlug())?->effect() === $effect)) {
            foreach ($this->registry->all() as $slug => $candidate) {
                if ($candidate->effect() === $effect) {
                    $paths[] = "resources/css/themes/{$slug}.css";

                    break;
                }
            }
        }

        return array_values(array_filter($paths, fn (string $path): bool => is_file(base_path($path))));
    }

    /**
     * The theme of a record, saved or not, after every check that guards what
     * is printed.
     *
     * @throws InvalidArgumentException when the record cannot be used
     */
    public function make(CustomTheme $record): StoredTheme
    {
        $base = $this->registry->find($record->base_theme)
            ?? throw new InvalidArgumentException("Unknown base theme {$record->base_theme}.");
        $theme = new StoredTheme($record, $base);
        $this->validator->validate($theme);

        return $theme;
    }

    /** The next read takes the themes from the database. */
    public function forget(): void
    {
        $this->rows = null;
        $this->stored = [];
        Cache::forget(self::CACHE_KEY);
    }

    private function stored(string $slug): ?StoredTheme
    {
        // Any other slug names a theme of the code, present or removed.
        if (preg_match(CustomTheme::SLUG_PATTERN, $slug) !== 1) {
            return null;
        }

        $isRemembered = ! $this->inTransaction();

        if ($isRemembered && array_key_exists($slug, $this->stored)) {
            return $this->stored[$slug];
        }

        $row = $this->rows()[$slug] ?? null;
        $theme = $row === null ? null : $this->build($slug, $row);

        if ($isRemembered) {
            $this->stored[$slug] = $theme;
        }

        return $theme;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function build(string $slug, array $row): ?StoredTheme
    {
        try {
            return $this->make((new CustomTheme)->newFromBuilder($row));
        } catch (Throwable $exception) {
            report(new RuntimeException("Custom theme {$slug} is skipped: {$exception->getMessage()}", previous: $exception));

            return null;
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        // What an open transaction shows may be rolled back: never kept.
        $isRemembered = ! $this->inTransaction();

        if ($isRemembered && $this->rows !== null) {
            return $this->rows;
        }

        try {
            /** @var array<string, array<string, mixed>> $rows */
            $rows = $isRemembered
                ? Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn (): array => $this->load())
                : $this->load();
        } catch (Throwable $exception) {
            /*
             * No table yet (the code is deployed before the migration runs),
             * or no database or cache: pages keep working with the themes of
             * the code for this request.
             */
            report($exception);
            $rows = [];
        }

        if ($isRemembered) {
            $this->rows = $rows;
        }

        return $rows;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function load(): array
    {
        return CustomTheme::query()
            ->toBase()
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->slug => (array) $row])
            ->all();
    }

    /** As DB::afterCommit() sees it, so the transaction around a test does not count. */
    private function inTransaction(): bool
    {
        return app('db.transactions')->callbackApplicableTransactions()->isNotEmpty();
    }
}
