<?php

namespace App\Actions\Admin;

use App\Data\Admin\Dashboard\DashboardWidgetData;
use App\Enums\DashboardWidget;
use App\Models\DashboardPreference;
use App\Models\User;

/**
 * The widgets a user may see, in their saved order. Widgets without a saved
 * entry (new ones) follow in default order; saved ones the user may no longer
 * open or that no longer exist are dropped.
 */
class ResolveDashboardLayout
{
    /**
     * @return list<DashboardWidgetData>
     */
    public function handle(User $user): array
    {
        $preference = DashboardPreference::query()->whereBelongsTo($user)->first();
        $saved = $preference === null ? [] : $preference->layout;
        $allowed = collect(DashboardWidget::cases())
            ->filter(fn (DashboardWidget $widget): bool => $widget->allowedFor($user))
            ->keyBy(fn (DashboardWidget $widget): string => $widget->value);

        $entries = collect($saved)->keyBy('id');
        $order = collect($saved)->pluck('id')
            ->filter(fn (mixed $id): bool => $allowed->has($id))
            ->merge($allowed->keys())
            ->unique();

        return array_values($order
            ->map(function (string $id) use ($allowed, $entries): DashboardWidgetData {
                $widget = $allowed[$id];
                $entry = $entries->get($id);
                $ranges = $widget->ranges();
                $range = $entry['range'] ?? null;

                return new DashboardWidgetData(
                    id: $id,
                    visible: (bool) ($entry['visible'] ?? $widget->visibleByDefault()),
                    range: $ranges === [] ? null : (in_array($range, $ranges, true) ? $range : $ranges[0]),
                    ranges: $ranges,
                );
            })
            ->all());
    }
}
