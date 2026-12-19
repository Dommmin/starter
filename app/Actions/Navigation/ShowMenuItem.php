<?php

namespace App\Actions\Navigation;

use App\Actions\Audit\RecordAuditEvent;
use App\Enums\AuditAction;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\Content\ContentSnapshots;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Show a hidden menu item to visitors again (for example an item a change
 * set left hidden). The flag change is audited as `navigation.item_updated`
 * (`hidden: true → false`) in the same transaction. An item that points at
 * a page or an article visitors cannot see stays hidden.
 */
class ShowMenuItem
{
    public function __construct(
        private readonly RecordAuditEvent $audit,
        private readonly ContentSnapshots $snapshots,
    ) {}

    /**
     * @throws ValidationException When the target of the item is not visible (`hidden`).
     */
    public function handle(MenuItem $item, User $actor): MenuItem
    {
        return DB::transaction(function () use ($item, $actor): MenuItem {
            $locked = MenuItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (! $locked->hidden) {
                return $locked;
            }

            if (! $locked->hasVisibleTarget()) {
                throw ValidationException::withMessages([
                    'hidden' => __('admin.navigation.items.showTargetHidden'),
                ]);
            }

            $previous = $this->snapshots->capture($locked);

            $locked->forceFill([
                'hidden' => false,
                'updated_by' => $actor->id,
                'updated_at' => $locked->freshTimestamp(),
            ])->save();

            // The same revision rule as every other menu item change: a
            // version is stored when the content snapshot changed.
            if ($this->snapshots->capture($locked) != $previous) {
                $this->snapshots->record($locked, $actor->id, $previous);
            }

            $this->audit->handle(AuditAction::NavigationItemUpdated, $locked, $actor, [
                'hidden' => RecordAuditEvent::change(true, false),
            ]);

            return $locked;
        });
    }
}
