<?php

namespace App\Http\Requests\Admin\Assistant;

use App\Enums\AssistantFeature;
use Illuminate\Foundation\Http\FormRequest;

/**
 * One message of the chat: the prompt and the conversation it continues.
 * 404 while the chat is unavailable; the permission is the Gate
 * `use-assistant-chat` of the route.
 */
class SendChatMessageRequest extends FormRequest
{
    /**
     * Upper limit of the prompt in characters.
     */
    public const int PROMPT_MAX = 4_000;

    public function authorize(): bool
    {
        abort_unless(AssistantFeature::Chat->isAvailable(), 404);

        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'conversation_id' => ['nullable', 'string', 'uuid'],
            'prompt' => ['required', 'string', 'max:'.self::PROMPT_MAX],
        ];
    }

    /**
     * The conversation the message continues, or null for a new one.
     */
    public function conversationId(): ?string
    {
        $id = $this->input('conversation_id');

        return is_string($id) && $id !== '' ? $id : null;
    }

    public function prompt(): string
    {
        return trim($this->string('prompt')->toString());
    }
}
