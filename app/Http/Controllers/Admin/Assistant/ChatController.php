<?php

namespace App\Http\Controllers\Admin\Assistant;

use App\Actions\Assistant\SendChatMessage;
use App\Data\Admin\Assistant\ChatConversationData;
use App\Data\Admin\Assistant\ChatMessageData;
use App\Data\Admin\Assistant\ChatPageData;
use App\Data\Admin\Assistant\ChatRunData;
use App\Data\ChangeLog\ChangeSetData;
use App\Enums\AssistantFeature;
use App\Enums\ChangeSetStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Assistant\SendChatMessageRequest;
use App\Models\ChangeSet;
use App\Models\ChatMessageRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Contracts\VerifiesConversationOwnership;
use Laravel\Ai\Models\Conversation;

/**
 * The assistant chat screen: the conversations of the author with the
 * thread of the chosen one, and the message that starts the next answer.
 * A conversation of another user is refused before anything is read or
 * sent.
 */
class ChatController extends Controller
{
    /**
     * Conversations shown in the list; the thread keeps its newest messages.
     */
    private const int CONVERSATIONS_LIMIT = 30;

    private const int MESSAGES_LIMIT = 50;

    /** Published sets of a conversation that keep a card, so each can be undone. */
    private const int PUBLISHED_SETS_LIMIT = 10;

    public function __construct(private readonly ConversationStore $conversations) {}

    /**
     * The chat of the author; without a conversation only the list and an
     * empty thread.
     *
     * @throws AuthorizationException When the conversation belongs to somebody else.
     */
    public function index(Request $request, ?string $conversation = null): Response
    {
        /** @var User $user */
        $user = $request->user();

        $conversationId = $conversation === null ? null : $this->ownedConversation($user, $conversation);
        $run = $conversationId === null ? null : $this->lastRun($user, $conversationId);
        $reason = AssistantFeature::Chat->unavailableReason();

        return Inertia::render('admin/assistant/chat', new ChatPageData(
            conversations: $this->conversationList($user),
            conversationId: $conversationId,
            messages: $conversationId === null ? [] : $this->messages($conversationId),
            run: $run === null ? null : ChatRunData::fromRun($run),
            changeSets: $conversationId === null ? [] : $this->changeSets($user, $conversationId, $run),
            available: $reason === null,
            reason: $reason,
        ));
    }

    /**
     * Queue the answer of the message and come back to its conversation.
     *
     * @throws AuthorizationException When the conversation belongs to somebody else.
     */
    public function store(SendChatMessageRequest $request, SendChatMessage $send): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $conversationId = $request->conversationId();

        if ($conversationId !== null) {
            $this->ownedConversation($user, $conversationId);
        }

        $run = $send->handle($user, $conversationId, $request->prompt());

        return to_route('admin.assistant.chat', $run->conversation_id);
    }

    /**
     * The conversation of the author, or a refusal.
     *
     * @throws AuthorizationException
     */
    private function ownedConversation(User $user, string $conversationId): string
    {
        $store = $this->conversations;

        if (! $store instanceof VerifiesConversationOwnership
            || ! $store->conversationBelongsTo($conversationId, Conversation::participantType($user), Conversation::participantKey($user))) {
            throw new AuthorizationException;
        }

        return $conversationId;
    }

    /**
     * @return list<ChatConversationData>
     */
    private function conversationList(User $user): array
    {
        $rows = DB::table($this->conversationsTable())
            ->where('participant_type', $user->getMorphClass())
            ->where('participant_id', $user->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(self::CONVERSATIONS_LIMIT)
            ->get(['id', 'title', 'updated_at']);

        return array_values($rows->map(fn (object $row): ChatConversationData => new ChatConversationData(
            id: (string) $row->id,
            title: (string) $row->title,
            updatedAt: $this->timestamp($row->updated_at),
        ))->all());
    }

    /**
     * The newest messages of the thread, oldest first. Only the role, the
     * text and the time are read: the tool calls and the usage of a message
     * may hold content dumps.
     *
     * @return list<ChatMessageData>
     */
    private function messages(string $conversationId): array
    {
        $rows = DB::table($this->messagesTable())
            ->where('conversation_id', $conversationId)
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::MESSAGES_LIMIT)
            ->get(['role', 'content', 'created_at'])
            ->reverse()
            ->values();

        return array_values($rows->map(fn (object $row): ChatMessageData => new ChatMessageData(
            role: (string) $row->role,
            content: (string) $row->content,
            createdAt: $this->timestamp($row->created_at),
        ))->all());
    }

    /**
     * Every open set of the conversation the author may see, oldest first,
     * so a set of an earlier message can still be published or discarded;
     * then the published sets that are not fully undone, newest first and
     * capped, so an older one can still be undone from its card after a
     * reload; plus the set of the last message once it is closed, so its
     * outcome stays on the screen. A fully undone set is omitted, apart
     * from the one of the last message.
     *
     * @return list<ChangeSetData>
     */
    private function changeSets(User $user, string $conversationId, ?ChatMessageRun $run): array
    {
        $own = fn () => ChangeSet::query()
            ->where('conversation_id', $conversationId)
            ->where('user_id', $user->id);

        $open = $own()
            ->where(function ($query) use ($run): void {
                $query->where('status', ChangeSetStatus::Open->value);

                if ($run?->change_set_id !== null) {
                    $query->orWhere('id', $run->change_set_id);
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $published = $own()
            ->where('status', ChangeSetStatus::Published->value)
            ->whereNull('undone_at')
            ->whereNotIn('id', $open->modelKeys())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::PUBLISHED_SETS_LIMIT)
            ->get();

        // The open ones stay in the order of the thread; the closed set of
        // the last run belongs to the published group when it is one.
        [$first, $last] = $open->partition(fn (ChangeSet $set): bool => $set->status === ChangeSetStatus::Open);
        $sets = $first->concat($last->merge($published)->sortByDesc(fn (ChangeSet $set): array => [$set->created_at?->getTimestamp(), $set->id]));

        return array_values($sets
            ->filter(fn (ChangeSet $set): bool => $user->can('view', $set))
            ->map(fn (ChangeSet $set): ChangeSetData => ChangeSetData::fromSet($set, $user))
            ->all());
    }

    private function lastRun(User $user, string $conversationId): ?ChatMessageRun
    {
        return ChatMessageRun::query()
            ->where('conversation_id', $conversationId)
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    private function conversationsTable(): string
    {
        return (string) config('ai.conversations.tables.conversations', 'agent_conversations');
    }

    private function messagesTable(): string
    {
        return (string) config('ai.conversations.tables.messages', 'agent_conversation_messages');
    }

    private function timestamp(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value)->toIso8601String();
    }
}
