<?php

namespace App\Enums;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Events shown under the bell of the admin panel. The value is stored in
 * `notifications.type`. A new event is a new case here and a text under
 * `admin.notifications.kinds.*`.
 */
#[TypeScript]
enum PanelNotificationKind: string
{
    case ContactReceived = 'contactReceived';
    case ContactFailed = 'contactFailed';
    case CommentPending = 'commentPending';
    case MediaRejected = 'mediaRejected';

    /** Who receives the event, and who may still see it later. */
    public function permission(): Permission
    {
        return match ($this) {
            self::ContactReceived, self::ContactFailed => Permission::ContactMessagesView,
            self::CommentPending => Permission::CommentsModerate,
            self::MediaRejected => Permission::MediaAssetsView,
        };
    }

    public function isAvailable(): bool
    {
        return $this !== self::CommentPending || Module::Comments->isEnabled();
    }

    /** The panel screen where the event is handled. */
    public function url(int $subjectId): string
    {
        return match ($this) {
            self::ContactReceived, self::ContactFailed => route('admin.contact.show', $subjectId, absolute: false),
            self::CommentPending => route('admin.comments.index', absolute: false),
            self::MediaRejected => route('admin.media.edit', $subjectId, absolute: false),
        };
    }
}
