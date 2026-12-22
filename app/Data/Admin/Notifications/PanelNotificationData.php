<?php

namespace App\Data\Admin\Notifications;

use App\Enums\PanelNotificationKind;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
class PanelNotificationData extends Data
{
    /**
     * @param  string|null  $url  Null when the user may not open the screen.
     */
    public function __construct(
        public string $id,
        public PanelNotificationKind $kind,
        public ?string $label,
        public ?string $url,
        public bool $read,
        public string $createdAt,
    ) {}
}
