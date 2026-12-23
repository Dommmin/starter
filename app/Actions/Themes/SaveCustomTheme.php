<?php

namespace App\Actions\Themes;

use App\Actions\Audit\RecordAuditEvent;
use App\Data\Admin\Themes\ThemeFormData;
use App\Enums\AuditAction;
use App\Exceptions\UnreadableTheme;
use App\Models\CustomTheme;
use App\Models\User;
use App\Themes\Stored\StoredTheme;
use App\Themes\Stored\ThemeDrafts;
use App\Themes\ThemeCatalogue;
use App\Themes\ThemeReadability;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Save a copy of a theme or change the name and settings of a stored one, with
 * the audit entry, in one transaction. The base theme, the slug, the overrides
 * and the custom CSS of a stored theme stay as they are. Two themes may share
 * a name; the slug tells them apart.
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
     *
     * @throws ValidationException On `source` or `contrast`.
     */
    public function create(User $actor, string $source, string $name, array $settings): CustomTheme
    {
        return DB::transaction(function () use ($actor, $source, $name, $settings): CustomTheme {
            $theme = $this->drafts->copyOf($source)
                ?? throw ValidationException::withMessages(['source' => __('admin.themes.sourceMissing')]);

            $theme->fill(['name' => $name, 'settings' => $settings, 'updated_by' => $actor->id]);
            $this->guardResult($theme);
            $this->insert($theme);

            $this->audit->handle(AuditAction::ThemeCreated, $theme, $actor, [
                'name' => RecordAuditEvent::change(null, $name),
                ...$this->settingChanges([], $settings),
            ]);

            return $theme;
        });
    }

    /**
     * @param  array<string, string>  $settings  Only the ones that differ from the base theme.
     * @param  string  $expectedVersion  Version of the edited form (ThemeFormData).
     *
     * @throws ValidationException On `conflict`, `theme` or `contrast`.
     */
    public function update(User $actor, CustomTheme $theme, string $name, array $settings, string $expectedVersion): CustomTheme
    {
        return DB::transaction(function () use ($actor, $theme, $name, $settings, $expectedVersion): CustomTheme {
            $locked = CustomTheme::query()->whereKey($theme->id)->lockForUpdate()->firstOrFail();

            if ($expectedVersion !== ThemeFormData::versionOf($locked)) {
                throw ValidationException::withMessages(['conflict' => __('admin.themes.conflict')]);
            }

            $changes = [
                ...($locked->name === $name ? [] : ['name' => RecordAuditEvent::change($locked->name, $name)]),
                ...$this->settingChanges($locked->settings, $settings),
            ];

            $locked->fill(['name' => $name, 'settings' => $settings]);
            $this->guardResult($locked);

            // Also true when only a setting that no longer exists goes away.
            if ($locked->isDirty()) {
                $locked->fill(['updated_by' => $actor->id])->save();
                $this->audit->handle(AuditAction::ThemeUpdated, $locked, $actor, $changes);
            }

            return $locked;
        });
    }

    /**
     * The whole result is checked, stored overrides included.
     *
     * @throws ValidationException
     */
    private function guardResult(CustomTheme $record): void
    {
        try {
            $theme = $this->catalogue->make($record);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['theme' => __('admin.themes.broken')]);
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
