<?php

namespace App\Data\Admin\Assistant;

use App\Data\ChangeLog\ChangeSetData;
use App\Enums\AssistantFeature;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Props of the `admin/assistant/chat` screen: the conversations of the
 * author, the thread of the chosen one with the state of its last message
 * and the change sets its messages write into.
 */
#[TypeScript]
class ChatPageData extends Data
{
    /**
     * @param  list<ChatConversationData>  $conversations  Newest first.
     * @param  list<ChatMessageData>  $messages  Oldest first.
     * @param  list<ChangeSetData>  $changeSets  Open sets of the conversation and the closed set of the last message, oldest first.
     * @param  string|null  $reason  Code of {@see AssistantFeature} when the chat is unavailable.
     */
    public function __construct(
        public array $conversations,
        public ?string $conversationId,
        public array $messages,
        public ?ChatRunData $run,
        public array $changeSets,
        public bool $available,
        public ?string $reason,
    ) {}
}
