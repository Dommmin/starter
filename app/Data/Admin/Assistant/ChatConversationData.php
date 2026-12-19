<?php

namespace App\Data\Admin\Assistant;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One conversation of the author in the list of the chat screen.
 */
#[TypeScript]
class ChatConversationData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
        public ?string $updatedAt,
    ) {}
}
