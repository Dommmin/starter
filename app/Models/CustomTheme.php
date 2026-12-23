<?php

namespace App\Models;

use App\Casts\JsonArray;
use App\Themes\Stored\StoredTheme;
use App\Themes\ThemeCatalogue;
use Carbon\CarbonImmutable;
use Database\Factories\CustomThemeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A theme made in the panel: what differs from a theme of app/Themes. Read it
 * through ThemeCatalogue, which checks the values before they are printed
 * ({@see StoredTheme}).
 *
 * The slug never changes, because site settings refer to it, so it is not
 * mass assignable.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $base_theme
 * @property array{primary?: string, background?: string, text?: string, headingFont?: string, bodyFont?: string, radius?: string, effect?: string} $settings A missing key keeps the value of the base theme.
 * @property array{light?: array<string, string>, dark?: array<string, string>}|null $overrides
 * @property string|null $custom_css
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'base_theme', 'settings', 'overrides', 'custom_css', 'updated_by'])]
class CustomTheme extends Model
{
    /** @use HasFactory<CustomThemeFactory> */
    use HasFactory;

    public const string SLUG_PATTERN = '/\Acustom-[a-z0-9]{8}\z/';

    /** Slug of a theme that is only being tried and has no record yet. */
    public const string DRAFT_SLUG = 'custom-00000000';

    public static function newSlug(): string
    {
        return 'custom-'.Str::lower(Str::random(8));
    }

    /**
     * Whether the theme holds values that only `themes.advanced` may change,
     * valid or not.
     */
    public function hasAdvancedSettings(): bool
    {
        return array_filter($this->overrides ?? []) !== [] || ($this->custom_css ?? '') !== '';
    }

    /**
     * Not a model event: DatabaseSeeder runs without them.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        $isSaved = parent::save($options);
        $this->forgetCachedThemes();

        return $isSaved;
    }

    public function delete(): ?bool
    {
        $isDeleted = parent::delete();
        $this->forgetCachedThemes();

        return $isDeleted;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'settings' => JsonArray::class,
            'overrides' => JsonArray::class,
            'updated_by' => 'integer',
        ];
    }

    private function forgetCachedThemes(): void
    {
        DB::afterCommit(static fn () => app(ThemeCatalogue::class)->forget());
    }
}
