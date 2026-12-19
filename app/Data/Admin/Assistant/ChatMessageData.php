<?php

namespace App\Data\Admin\Assistant;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One message of the thread as the screen shows it. Tool calls, usage and
 * attachments of the message never leave the server.
 */
#[TypeScript]
class ChatMessageData extends Data
{
    public function __construct(
        /** `user` or `assistant`. */
        public string $role,
        public string $content,
        public ?string $createdAt,
    ) {}
}
