<?php

namespace App\Data\Admin\Notifications;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class NotificationCenterData extends Data
{
    /**
     * @param  list<PanelNotificationData>  $items  The newest entries first.
     */
    public function __construct(
        public int $unread,
        public array $items,
    ) {}
}
