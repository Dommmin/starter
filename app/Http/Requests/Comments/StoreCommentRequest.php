<?php

namespace App\Http\Requests\Comments;

use App\Models\Comment;
use App\Services\Spam\Turnstile;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A reader's comment. Who may post is decided by the route (signed in,
 * verified, module on); `website` is the honeypot.
 */
class StoreCommentRequest extends FormRequest
{
    public const int MAX_MENTIONS = 10;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Newlines count as one character, as in the textarea, and control
     * characters are dropped. Format characters stay: emoji need them.
     */
    protected function prepareForValidation(): void
    {
        $body = $this->input('body');

        if (is_string($body)) {
            $body = str_replace(["\r\n", "\r"], "\n", $body);
            $this->merge(['body' => trim((string) preg_replace('/(?![\n\t])\p{Cc}/u', '', $body))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...app(Turnstile::class)->rules(),
            // At least one character that is visible on screen.
            'body' => ['required', 'string', 'max:'.Comment::BODY_MAX_LENGTH, 'regex:/[^\s\p{C}\p{Z}]/u'],
            'parent_id' => ['nullable', 'integer'],
            'mentions' => ['nullable', 'array', 'max:'.self::MAX_MENTIONS],
            'mentions.*' => ['integer'],
            'website' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['turnstile_token.required' => __('public.spam.required')];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => __('public.comments.bodyLabel')];
    }

    /**
     * @return list<int>
     */
    public function mentionIds(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->validated('mentions', []))));
    }
}
