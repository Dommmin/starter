<?php

namespace App\Data\Admin\Assistant;

use App\Enums\ChatRunStatus;
use App\Models\ChatMessageRun;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * The state of the last message of a conversation: the screen polls it
 * while the answer is being written. Only the error code is exposed.
 */
#[TypeScript]
class ChatRunData extends Data
{
    public function __construct(
        public int $id,
        public ChatRunStatus $status,
        public ?string $error,
        public ?string $updatedAt,
    ) {}

    public static function fromRun(ChatMessageRun $run): self
    {
        return new self(
            id: $run->id,
            status: $run->status,
            error: $run->error,
            updatedAt: $run->updated_at?->toIso8601String(),
        );
    }
}
