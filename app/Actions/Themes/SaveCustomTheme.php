<?php

namespace App\Actions\Themes;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Admin\Themes\ThemeFormData;
use App\Enums\AuditAction;
use App\Exceptions\UnreadableTheme;
use App\Models\CustomTheme;
use App\Models\User;
use App\Support\Audit\AuditChanges;
use App\Themes\Stored\StoredTheme;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeReadability;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Save a copy of a theme or change the name and settings of a stored one, with
 * the audit entry, in one transaction. The base theme and the slug of a stored
 * theme stay as they are, and so do its overrides and custom CSS unless an
 * actor with `themes.advanced` sends them. Two themes may share a name; the
 * slug tells them apart.
 *
 * Such an actor may accept a look that is hard to read, on every save anew.
 * For anyone else a look is checked when they change it, so a theme accepted
 * that way can still be renamed.
 *
 * Changing the active theme publishes the change at once.
 */
class SaveCustomTheme
{
    private const int SLUG_ATTEMPTS = 5;

    public function __construct(
        private readonly ThemeDrafts $drafts,
        private readonly ThemeCatalogue $catalogue,
        private readonly ThemeReadability $readability,
        private readonly RecordAuditEvent $audit,
    ) {}

    /**
     * @param  string  $source  Slug of the theme to copy.
     * @param  array<string, string>  $settings  Only the ones that differ from the base theme.
     * @param  array{overrides?: array<string, array<string, string>>|null, custom_css?: string|null}  $advanced  Only the columns that change; needs `themes.advanced`.
     * @param  bool  $acceptsContrast  Save although colours are hard to read; needs `themes.advanced`.
     *
     * @throws AuthorizationException
     * @throws ValidationException On `source` or `contrast`.
     */
    public function create(User $actor, string $source, string $name, array $settings, array $advanced = [], bool $acceptsContrast = false): CustomTheme
    {
        $this->authorizeAdvanced($actor, $advanced, $acceptsContrast);

        return DB::transaction(function () use ($actor, $source, $name, $settings, $advanced, $acceptsContrast): CustomTheme {
            $theme = $this->drafts->copyOf($source)
                ?? throw ValidationException::withMessages(['source' => __('admin.themes.sourceMissing')]);

            $isLookChanged = AuditChanges::differs($theme->settings, $settings);
            $advancedChanges = $this->fillAdvanced($theme, $advanced);
            $theme->fill(['name' => $name, 'settings' => $settings, 'updated_by' => $actor->id]);
            $this->guardResult($actor, $theme, $isLookChanged, $acceptsContrast);
            $this->insert($theme);

            $this->audit->handle(AuditAction::ThemeCreated, $theme, $actor, [
                'name' => RecordAuditEvent::change(null, $name),
                ...$this->settingChanges([], $settings),
                ...$advancedChanges,
            ]);

            return $theme;
        });
    }

    /**
     * @param  array<string, string>  $settings  Only the ones that differ from the base theme.
     * @param  string  $expectedVersion  Version of the edited form (ThemeFormData).
     * @param  array{overrides?: array<string, array<string, string>>|null, custom_css?: string|null}  $advanced  Only the columns that change; needs `themes.advanced`.
     * @param  bool  $acceptsContrast  Save although colours are hard to read; needs `themes.advanced`.
     *
     * @throws AuthorizationException
     * @throws ValidationException On `conflict`, `theme` or `contrast`.
     */
    public function update(User $actor, CustomTheme $theme, string $name, array $settings, string $expectedVersion, array $advanced = [], bool $acceptsContrast = false): CustomTheme
    {
        $this->authorizeAdvanced($actor, $advanced, $acceptsContrast);

        return DB::transaction(function () use ($actor, $theme, $name, $settings, $expectedVersion, $advanced, $acceptsContrast): CustomTheme {
            $locked = CustomTheme::query()->whereKey($theme->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== ThemeFormData::versionOf($locked)) {
                throw ValidationException::withMessages(['conflict' => __('admin.themes.conflict')]);
            }

            $isLookChanged = AuditChanges::differs($locked->settings, $settings);
            $changes = [
                ...($locked->name === $name ? [] : ['name' => RecordAuditEvent::change($locked->name, $name)]),
                ...$this->settingChanges($locked->settings, $settings),
                ...$this->fillAdvanced($locked, $advanced),
            ];

            $locked->fill(['name' => $name, 'settings' => $settings]);
            $this->guardResult($actor, $locked, $isLookChanged, $acceptsContrast);

            // Also true when only a setting that no longer exists goes away.
            if ($locked->isDirty()) {
                $locked->fill(['updated_by' => $actor->id])->save();
                $this->audit->handle(AuditAction::ThemeUpdated, $locked, $actor, $changes);
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $advanced
     *
     * @throws AuthorizationException
     */
    private function authorizeAdvanced(User $actor, array $advanced, bool $acceptsContrast): void
    {
        if ($advanced !== [] || $acceptsContrast) {
            Gate::forUser($actor)->authorize('advanced', CustomTheme::class);
        }
    }

    /**
     * Fill in the advanced values that differ. The audit entry says only that
     * they changed: administrators without the permission read it.
     *
     * @param  array{overrides?: array<string, array<string, string>>|null, custom_css?: string|null}  $advanced
     * @return array<string, array{redacted: true}>
     */
    private function fillAdvanced(CustomTheme $theme, array $advanced): array
    {
        $changes = [];

        if (array_key_exists('overrides', $advanced)
            && AuditChanges::differs(array_filter($theme->overrides ?? []), array_filter($advanced['overrides'] ?? []))) {
            $theme->overrides = $advanced['overrides'];
            $changes['overrides'] = RecordAuditEvent::redacted();
        }

        if (array_key_exists('custom_css', $advanced) && ($theme->custom_css ?? '') !== ($advanced['custom_css'] ?? '')) {
            $theme->custom_css = $advanced['custom_css'];
            $changes['custom_css'] = RecordAuditEvent::redacted();
        }

        return $changes;
    }

    /**
     * The whole result is checked, stored overrides included.
     *
     * @throws ValidationException
     */
    private function guardResult(User $actor, CustomTheme $record, bool $isLookChanged, bool $acceptsContrast): void
    {
        try {
            $theme = $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['theme' => __('admin.themes.broken')]);
        }

        if ($acceptsContrast || (! $isLookChanged && Gate::forUser($actor)->denies('advanced', CustomTheme::class))) {
            return;
        }

        $failures = $this->readability->failures($theme);

        if ($failures !== []) {
            throw UnreadableTheme::because($failures);
        }
    }

    /**
     * Each attempt has its own savepoint, because PostgreSQL gives up the
     * transaction after a failed insert.
     */
    private function insert(CustomTheme $theme): void
    {
        for ($attempt = 1; ; $attempt++) {
            $theme->forceFill(['slug' => CustomTheme::newSlug()]);

            try {
                DB::transaction(fn (): bool => $theme->save());

                return;
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt === self::SLUG_ATTEMPTS) {
                    throw $exception;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, string>  $new
     * @return array<string, array{old: mixed, new: mixed}>
     */
    private function settingChanges(array $old, array $new): array
    {
        $changes = [];

        foreach (StoredTheme::SETTINGS as $setting) {
            if (($old[$setting] ?? null) !== ($new[$setting] ?? null)) {
                $changes[$setting] = RecordAuditEvent::change($old[$setting] ?? null, $new[$setting] ?? null);
            }
        }

        return $changes;
    }
}
