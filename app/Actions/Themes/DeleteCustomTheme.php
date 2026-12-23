<?php

namespace App\Actions\Themes;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Settings\UpdateSiteSettings;
use App\Enums\AuditAction;
use App\Models\CustomTheme;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Delete a theme made in the panel, unless it is the active one. The settings
 * row is locked first, as in {@see UpdateSiteSettings}, which looks for the
 * chosen theme again under the same lock: a theme cannot be activated and
 * deleted at the same time.
 *
 * Before the first save of the settings there is no row to lock, but that save
 * locks the chosen theme too. The active theme is therefore read only once the
 * theme is locked. The right to delete is checked then too, because the theme
 * may have got advanced settings in the meantime.
 */
class DeleteCustomTheme
{
    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @throws AuthorizationException When the actor may not delete the theme as it is now.
     * @throws ValidationException When the theme is active (`theme`).
     */
    public function handle(User $actor, CustomTheme $theme): void
    {
        DB::transaction(function () use ($actor, $theme): void {
            SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->lockForUpdate()->value('id');
            $locked = CustomTheme::query()->whereKey($theme->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($actor)->authorize('delete', $locked);

            if ($locked->slug === SiteSetting::query()->whereKey(SiteSetting::SINGLETON_ID)->value('theme')) {
                throw ValidationException::withMessages(['theme' => __('admin.themes.deleteActive')]);
            }

            $this->audit->handle(AuditAction::ThemeDeleted, $locked, $actor, [
                'name' => RecordAuditEvent::change($locked->name, null),
            ]);

            $locked->delete();
        });
    }
}
