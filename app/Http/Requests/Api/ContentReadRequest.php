<?php

namespace App\Http\Requests\Api;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Read lists an agent checks before writing, drafts included: for accounts
 * that may list articles in the panel.
 */
class ContentReadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->canUseContentApi() && $user->can('viewAny', Article::class);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['page' => ['sometimes', 'integer', 'min:1']];
    }
}
