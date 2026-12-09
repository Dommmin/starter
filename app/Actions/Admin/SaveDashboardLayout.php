<?php

namespace App\Actions\Admin;

use App\Enums\DashboardWidget;
use App\Models\DashboardPreference;
use App\Models\User;

/**
 * Store the user's dashboard layout. Only widgets the user may open are kept,
 * once each, and a range is kept only when the widget offers it.
 */
class SaveDashboardLayout
{
    /**
     * @param  list<array{id: string, visible: bool, range?: int|null}>  $layout
     */
    public function handle(User $user, array $layout): void
    {
        $clean = [];

        foreach ($layout as $entry) {
            $widget = DashboardWidget::tryFrom($entry['id']);

            if ($widget === null || ! $widget->allowedFor($user) || isset($clean[$widget->value])) {
                continue;
            }

            $range = $entry['range'] ?? null;
            $clean[$widget->value] = [
                'id' => $widget->value,
                'visible' => $entry['visible'],
                'range' => in_array($range, $widget->ranges(), true) ? $range : null,
            ];
        }

        $preference = DashboardPreference::query()->whereBelongsTo($user)->first() ?? new DashboardPreference;
        $preference->layout = array_values($clean);
        $preference->user()->associate($user);
        $preference->save();
    }

    /**
     * Back to the default layout.
     */
    public function reset(User $user): void
    {
        DashboardPreference::query()->whereBelongsTo($user)->delete();
    }
}
